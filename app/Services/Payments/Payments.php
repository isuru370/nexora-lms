<?php

namespace App\Services\Payments;

use App\Enums\EnrolmentStatus;
use App\Models\Enrolment;
use App\Models\IncomeType;
use App\Models\OfferingItem;
use App\Models\Payment;
use App\Models\PaymentLine;
use App\Models\PaymentPeriod;
use App\Models\Receipt;
use App\Models\Student;
use App\Models\Teacher;
use App\Models\User;
use App\Services\Money\IncomeSplitter;
use App\Support\AuditLogger;
use App\Support\Month;
use App\Tenancy\CurrentTeacher;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

/**
 * Money from students. One payment can hold several lines:
 *
 *   class_fee  a class's months (up to 3 per class)
 *   admission  the site's admission fee, once per student (Settings → Payments)
 *   item       a class extra: seminar, tute, paper; once per student
 *   income     other income taken at the office (ID card, certificate…)
 *
 * Online: the student sends one slip → pending → the owner / an assistant
 * approves (a receipt REC-00001…) or rejects. At the office: approved at
 * once, with a receipt. A receipt is voided, never deleted; voiding opens
 * its months / admission / extras to be paid again.
 */
class Payments
{
    public const DISK = 'local';

    public function __construct(private CurrentTeacher $current, private IncomeSplitter $splitter) {}

    // ---------------------------------------------------------------- what is open to pay

    /**
     * Months this student can pay now in this class: last month, this month
     * and the next two, inside the class's dates, not paid / free / waiting.
     *
     * @return list<string>
     */
    public function payableMonths(Enrolment $enrolment): array
    {
        $offering = $enrolment->offering;
        $current = Month::current();
        $window = [Month::previous($current), $current, Month::next($current), Month::next(Month::next($current))];

        $taken = PaymentPeriod::query()->where('enrolment_id', $enrolment->id)->whereIn('month', $window)->pluck('month')->all();
        $waiting = PaymentLine::query()->where('enrolment_id', $enrolment->id)->where('kind', PaymentLine::CLASS_FEE)
            ->whereHas('payment', fn ($q) => $q->pending())->pluck('months')->flatten()->filter()->all();
        $first = $offering->starts_on ? Month::of($offering->starts_on) : null;
        $last = $offering->ends_on ? Month::of($offering->ends_on) : null;
        $joined = $enrolment->enrolled_at ? Month::of($enrolment->enrolled_at) : null;

        return array_values(array_filter($window, fn (string $m) => ! in_array($m, $taken, true)
            && ! in_array($m, $waiting, true)
            && ($first === null || $m >= $first)
            && ($last === null || $m <= $last)
            // last month only if they were already in the class then
            && ($m !== $window[0] || ($joined !== null && $joined <= $m))));
    }

    /**
     * Class extras this student already has: paid, or on a slip waiting.
     *
     * @return array{paid: list<int>, waiting: list<int>}
     */
    public function takenItems(Student $student): array
    {
        $lines = PaymentLine::query()->where('kind', PaymentLine::ITEM)
            ->whereHas('payment', fn ($q) => $q->where('student_id', $student->id)->whereIn('status', [Payment::APPROVED, Payment::PENDING]))
            ->with('payment:id,status')->get(['id', 'payment_id', 'offering_item_id']);

        return [
            'paid' => $lines->filter(fn ($l) => $l->payment->status === Payment::APPROVED)->pluck('offering_item_id')->map(fn ($id) => (int) $id)->values()->all(),
            'waiting' => $lines->filter(fn ($l) => $l->payment->status === Payment::PENDING)->pluck('offering_item_id')->map(fn ($id) => (int) $id)->values()->all(),
        ];
    }

    /**
     * none (not asked) | due | waiting (on a slip) | paid | waived
     */
    public function admissionState(Student $student): string
    {
        return match ($student->admission) {
            Student::ADMISSION_PAID => 'paid',
            Student::ADMISSION_WAIVED => 'waived',
            Student::ADMISSION_DUE => PaymentLine::query()->where('kind', PaymentLine::ADMISSION)
                ->whereHas('payment', fn ($q) => $q->pending()->where('student_id', $student->id))->exists() ? 'waiting' : 'due',
            default => 'none',
        };
    }

    /**
     * Everything this student can pay now. Online: only extras open online.
     *
     * @return array{admission: ?float, classes: Collection<int, array{enrolment: Enrolment, months: list<string>, fee: float, items: Collection<int, OfferingItem>}>}
     */
    public function payable(Student $student, bool $online = true): array
    {
        $site = $this->current->require();
        $taken = $this->takenItems($student);
        $taken = [...$taken['paid'], ...$taken['waiting']];

        $classes = Enrolment::query()
            ->where('student_id', $student->id)->where('status', EnrolmentStatus::Active)
            ->with(['offering.items', 'feeOption'])->get()
            ->filter(fn (Enrolment $e) => $e->offering && (! $online || $e->offering->is_published))
            ->map(function (Enrolment $e) use ($online, $taken) {
                $items = $e->offering->items
                    ->filter(fn (OfferingItem $i) => $i->is_active && ! in_array($i->id, $taken, true)
                        && (! $online || ($i->online && ($i->show_until === null || $i->show_until->toDateString() >= Month::today()->toDateString()))))
                    ->values();

                return [
                    'enrolment' => $e,
                    'months' => $e->offering->isClass() && ! $e->isFree() ? $this->payableMonths($e) : [],
                    'fee' => $e->feeAmount(),
                    'items' => $items,
                ];
            })
            ->filter(fn (array $row) => $row['months'] !== [] || $row['items']->isNotEmpty())
            ->sortBy(fn (array $row) => $row['enrolment']->offering->title)
            ->values();

        return [
            'admission' => $site->asksAdmission() && $this->admissionState($student) === 'due' ? (float) $site->admission_fee : null,
            'classes' => $classes,
        ];
    }

    public function hasSomethingToPay(Student $student): bool
    {
        $open = $this->payable($student);

        return $open['admission'] !== null || $open['classes']->isNotEmpty();
    }

    // ---------------------------------------------------------------- taking money

    /**
     * The student's slip. The admission fee, when due, is always on it.
     *
     * @param  array{months?: array<int, list<string>>, items?: list<int>}  $basket
     */
    public function submitSlip(Student $student, array $basket, UploadedFile $slip, ?string $paidOn, ?string $ref, User $by): Payment
    {
        $lines = $this->checkBasket($student, $basket + ['admission' => true], online: true);
        $path = $slip->store('payments/'.$student->teacher_id, self::DISK);

        $payment = DB::transaction(function () use ($student, $lines, $path, $paidOn, $ref, $by) {
            $payment = Payment::create([
                'teacher_id' => $student->teacher_id, 'student_id' => $student->id, 'method' => 'slip',
                'amount' => collect($lines)->sum('amount'), 'status' => Payment::PENDING, 'slip_path' => $path,
                'paid_on' => $paidOn, 'bank_ref' => $ref, 'submitted_by' => $by->id,
            ]);
            $this->writeLines($payment, $lines);

            return $payment;
        });

        AuditLogger::log('payment.slip_sent', $payment, ['lines' => count($lines), 'amount' => (float) $payment->amount]);

        return $payment;
    }

    /**
     * Money taken at the office for a student: months, extras, the admission
     * fee. Approved at once, with a receipt.
     *
     * @param  array{months?: array<int, list<string>>, items?: list<int>, admission?: bool}  $basket
     */
    public function recordAtOffice(Student $student, array $basket, string $method, ?string $note, User $by): Payment
    {
        $lines = $this->checkBasket($student, $basket, online: false);

        $payment = DB::transaction(function () use ($student, $lines, $method, $note, $by) {
            $payment = $this->createApproved($student->teacher_id, $student->id, null, $method, collect($lines)->sum('amount'), $note, $by);
            $this->writeLines($payment, $lines);
            $this->settle($payment, $by);
            $this->issueReceipt($payment, $by);

            return $payment;
        });

        AuditLogger::log('payment.office', $payment, ['lines' => count($lines), 'amount' => (float) $payment->amount, 'receipt' => $payment->receipt_no]);

        return $payment;
    }

    /**
     * Other income at the office: for a student, or for someone named.
     */
    public function recordIncome(?Student $student, ?string $payerName, IncomeType $type, float $amount, string $method, ?string $note, User $by): Payment
    {
        $site = $this->current->require();

        $payment = DB::transaction(function () use ($site, $student, $payerName, $type, $amount, $method, $note, $by) {
            $payment = $this->createApproved($site->id, $student?->id, $student ? null : $payerName, $method, $amount, $note, $by);
            $payment->lines()->create([
                'teacher_id' => $site->id, 'kind' => PaymentLine::INCOME, 'income_type_id' => $type->id,
                'label' => $type->name, 'amount' => $amount,
            ]);
            $this->issueReceipt($payment, $by);

            return $payment;
        });

        AuditLogger::log('payment.income', $payment, ['type' => $type->name, 'amount' => $amount, 'receipt' => $payment->receipt_no]);

        return $payment;
    }

    public function approve(Payment $payment, User $by): void
    {
        if (! $payment->isPending()) {
            throw ValidationException::withMessages(['payment' => __('This payment was already checked.')]);
        }

        DB::transaction(function () use ($payment, $by) {
            $payment->update(['status' => Payment::APPROVED, 'reviewed_by' => $by->id, 'reviewed_at' => now(), 'reject_reason' => null]);
            $this->settle($payment, $by);
            $this->issueReceipt($payment, $by);
        });

        AuditLogger::log('payment.approved', $payment, ['receipt' => $payment->receipt_no]);
    }

    public function reject(Payment $payment, string $reason, User $by): void
    {
        if (! $payment->isPending()) {
            throw ValidationException::withMessages(['payment' => __('This payment was already checked.')]);
        }

        $payment->update(['status' => Payment::REJECTED, 'reject_reason' => $reason, 'reviewed_by' => $by->id, 'reviewed_at' => now()]);
        AuditLogger::log('payment.rejected', $payment, ['reason' => $reason]);
    }

    /**
     * Cancel a receipt: kept and marked VOID; its months, admission and
     * extras are open to pay again.
     */
    public function void(Receipt $receipt, string $reason, User $by): void
    {
        if ($receipt->isVoid()) {
            throw ValidationException::withMessages(['receipt' => __('This receipt is already void.')]);
        }

        DB::transaction(function () use ($receipt, $reason, $by) {
            $payment = $receipt->payment()->with('lines')->lockForUpdate()->firstOrFail();
            $receipt->update(['voided_at' => now(), 'voided_by' => $by->id, 'void_reason' => $reason]);
            $this->splitter->void($receipt);
            $payment->update(['status' => Payment::VOID]);

            PaymentPeriod::query()->where('payment_id', $payment->id)->where('source', PaymentPeriod::SOURCE_PAYMENT)->delete();

            if ($payment->student_id && $payment->lines->contains('kind', PaymentLine::ADMISSION)) {
                Student::query()->whereKey($payment->student_id)->where('admission', Student::ADMISSION_PAID)
                    ->update(['admission' => Student::ADMISSION_DUE]);
            }
        });

        AuditLogger::log('receipt.voided', $receipt, ['receipt' => $receipt->receipt_no, 'reason' => $reason]);
    }

    /**
     * The slip's file path, for the student who sent it and the owner / assistants.
     */
    public function slip(Payment $payment): ?string
    {
        return $payment->slip_path && Storage::disk(self::DISK)->exists($payment->slip_path)
            ? Storage::disk(self::DISK)->path($payment->slip_path)
            : null;
    }

    public function siteForView(): Teacher
    {
        return $this->current->require();
    }

    // ---------------------------------------------------------------- inside

    /**
     * @param  array{months?: array<int, list<string>>, items?: list<int>, admission?: bool}  $basket
     * @return list<array<string, mixed>>
     */
    private function checkBasket(Student $student, array $basket, bool $online): array
    {
        $site = $this->current->require();
        $lines = [];

        // Admission: online it is always on the slip while due; at the office when ticked.
        if (($basket['admission'] ?? false) && $site->asksAdmission() && $this->admissionState($student) === 'due') {
            $lines[] = ['kind' => PaymentLine::ADMISSION, 'amount' => (float) $site->admission_fee, 'label' => __('Admission fee')];
        }

        foreach ($basket['months'] ?? [] as $enrolmentId => $months) {
            $months = array_values(array_unique(array_filter((array) $months, 'is_string')));
            if ($months === []) {
                continue;
            }
            sort($months);

            $enrolment = Enrolment::query()->where('student_id', $student->id)->with(['offering', 'feeOption'])->find((int) $enrolmentId);

            if (! $enrolment || $enrolment->status !== EnrolmentStatus::Active || ! $enrolment->offering->isClass() || $enrolment->isFree()) {
                throw ValidationException::withMessages(['months' => __('Nothing to pay for one of these classes.')]);
            }
            if (count($months) > Payment::MAX_MONTHS) {
                throw ValidationException::withMessages(['months' => __('Up to :max months for each class.', ['max' => Payment::MAX_MONTHS])]);
            }
            if (array_diff($months, $this->payableMonths($enrolment)) !== []) {
                throw ValidationException::withMessages(['months' => __('One of these months is already paid, free or waiting to be checked.')]);
            }

            $lines[] = ['kind' => PaymentLine::CLASS_FEE, 'enrolment' => $enrolment, 'offering_id' => $enrolment->offering_id,
                'months' => $months, 'amount' => $enrolment->feeAmount() * count($months)];
        }

        $itemIds = array_values(array_unique(array_map('intval', $basket['items'] ?? [])));
        if ($itemIds !== []) {
            $open = $this->payable($student, $online)['classes']->flatMap(fn ($row) => $row['items'])->keyBy('id');

            foreach ($itemIds as $id) {
                $item = $open->get($id) ?? throw ValidationException::withMessages(['items' => __('One of these extras is already paid, waiting, or not open to pay.')]);
                $lines[] = ['kind' => PaymentLine::ITEM, 'offering_id' => $item->offering_id, 'item' => $item, 'label' => $item->name, 'amount' => (float) $item->amount];
            }
        }

        if ($lines === []) {
            throw ValidationException::withMessages(['months' => __('Pick what you are paying for.')]);
        }

        return $lines;
    }

    /**
     * @param  list<array<string, mixed>>  $lines
     */
    private function writeLines(Payment $payment, array $lines): void
    {
        foreach ($lines as $line) {
            $payment->lines()->create([
                'teacher_id' => $payment->teacher_id,
                'kind' => $line['kind'],
                'enrolment_id' => isset($line['enrolment']) ? $line['enrolment']->id : null,
                'offering_id' => $line['offering_id'] ?? null,
                'offering_item_id' => isset($line['item']) ? $line['item']->id : null,
                'label' => $line['label'] ?? null,
                'months' => $line['months'] ?? null,
                'amount' => $line['amount'],
            ]);
        }
    }

    private function createApproved(int $siteId, ?int $studentId, ?string $payerName, string $method, float $amount, ?string $note, User $by): Payment
    {
        return Payment::create([
            'teacher_id' => $siteId, 'student_id' => $studentId, 'payer_name' => $payerName, 'method' => $method,
            'amount' => $amount, 'status' => Payment::APPROVED, 'paid_on' => Month::today()->toDateString(), 'note' => $note,
            'submitted_by' => $by->id, 'reviewed_by' => $by->id, 'reviewed_at' => now(),
        ]);
    }

    /**
     * An approved payment: its months are paid, its admission is paid.
     */
    private function settle(Payment $payment, User $by): void
    {
        foreach ($payment->lines()->get() as $line) {
            if ($line->kind === PaymentLine::CLASS_FEE) {
                foreach ($line->months ?? [] as $month) {
                    $period = PaymentPeriod::query()->firstOrNew(['enrolment_id' => $line->enrolment_id, 'month' => $month]);
                    if (! $period->exists) {
                        $period->fill(['teacher_id' => $payment->teacher_id, 'source' => PaymentPeriod::SOURCE_PAYMENT, 'payment_id' => $payment->id, 'granted_by' => $by->id])->save();
                    }
                }
            }

            if ($line->kind === PaymentLine::ADMISSION && $payment->student_id) {
                Student::query()->whereKey($payment->student_id)->update(['admission' => Student::ADMISSION_PAID]);
            }
        }
    }

    /**
     * REC-00001, REC-00002… per site; numbers are never reused.
     */
    private function issueReceipt(Payment $payment, User $by): Receipt
    {
        $last = (int) Receipt::query()->withoutGlobalScopes()->where('teacher_id', $payment->teacher_id)->lockForUpdate()->max('number');
        $number = $last + 1;

        $receipt = Receipt::create([
            'teacher_id' => $payment->teacher_id, 'number' => $number, 'receipt_no' => Receipt::format($number),
            'payment_id' => $payment->id, 'student_id' => $payment->student_id, 'amount' => $payment->amount,
            'method' => $payment->method, 'issued_at' => now(), 'issued_by' => $by->id,
        ]);
        $payment->forceFill(['receipt_no' => $receipt->receipt_no])->save();
        $this->splitter->split($receipt->setRelation('payment', $payment));

        return $receipt;
    }
}
