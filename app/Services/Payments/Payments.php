<?php

namespace App\Services\Payments;

use App\Enums\EnrolmentStatus;
use App\Models\Enrolment;
use App\Models\Payment;
use App\Models\PaymentLine;
use App\Models\PaymentPeriod;
use App\Models\Student;
use App\Models\User;
use App\Support\AuditLogger;
use App\Support\Month;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

/**
 * Class fee payments (monthly classes). One slip can pay several classes:
 *
 *   student: pick classes and up to 3 months each -> pay into the site's
 *            bank -> upload one slip -> pending
 *   owner / assistants: approve (every month on it becomes paid, one receipt)
 *            or reject (with a reason); or take cash (approved at once)
 *
 * A pending slip does not open the class. Slips are kept on the private disk.
 * Institute teachers never see slips or amounts of other classes.
 */
class Payments
{
    public const DISK = 'local';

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
        $waiting = PaymentLine::query()->where('enrolment_id', $enrolment->id)
            ->whereHas('payment', fn ($q) => $q->pending())->pluck('months')->flatten()->all();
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
     * The student's classes that can be paid now, with their open months.
     *
     * @return Collection<int, array{enrolment: Enrolment, months: list<string>, fee: float}>
     */
    public function payableClasses(Student $student): Collection
    {
        return Enrolment::query()
            ->where('student_id', $student->id)->where('status', EnrolmentStatus::Active)
            ->with(['offering', 'feeOption'])->get()
            ->filter(fn (Enrolment $e) => $e->offering && $e->offering->isClass() && $e->offering->is_published && ! $e->isFree())
            ->map(fn (Enrolment $e) => ['enrolment' => $e, 'months' => $this->payableMonths($e), 'fee' => $e->feeAmount()])
            ->filter(fn (array $row) => $row['months'] !== [])
            ->sortBy(fn (array $row) => $row['enrolment']->offering->title)
            ->values();
    }

    /**
     * @param  array<int, list<string>>  $picked  enrolment id => months
     */
    public function submitSlip(Student $student, array $picked, UploadedFile $slip, ?string $paidOn, ?string $ref, User $by): Payment
    {
        $lines = $this->checkLines($student, $picked);
        $path = $slip->store('payments/'.$student->teacher_id, self::DISK);

        $payment = DB::transaction(function () use ($student, $lines, $path, $paidOn, $ref, $by) {
            $payment = Payment::create([
                'teacher_id' => $student->teacher_id,
                'student_id' => $student->id,
                'method' => 'slip',
                'amount' => collect($lines)->sum('amount'),
                'status' => Payment::PENDING,
                'slip_path' => $path,
                'paid_on' => $paidOn,
                'bank_ref' => $ref,
                'submitted_by' => $by->id,
            ]);
            $this->writeLines($payment, $lines);

            return $payment;
        });

        AuditLogger::log('payment.slip_sent', $payment, ['lines' => count($lines), 'amount' => (float) $payment->amount]);

        return $payment;
    }

    public function approve(Payment $payment, User $by): void
    {
        if (! $payment->isPending()) {
            throw ValidationException::withMessages(['payment' => __('This payment was already checked.')]);
        }

        DB::transaction(function () use ($payment, $by) {
            $this->markMonthsPaid($payment, $by);
            $payment->update([
                'status' => Payment::APPROVED, 'reviewed_by' => $by->id, 'reviewed_at' => now(),
                'reject_reason' => null, 'receipt_no' => $this->nextReceiptNo($payment->teacher_id),
            ]);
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
     * Cash taken by the owner / an assistant, for one class: approved at once.
     *
     * @param  list<string>  $months
     */
    public function recordCash(Enrolment $enrolment, array $months, float $amount, User $by): Payment
    {
        $lines = $this->checkLines($enrolment->student, [$enrolment->id => $months]);
        $lines[0]['amount'] = $amount;

        $payment = DB::transaction(function () use ($enrolment, $lines, $amount, $by) {
            $payment = Payment::create([
                'teacher_id' => $enrolment->teacher_id,
                'student_id' => $enrolment->student_id,
                'method' => 'cash',
                'amount' => $amount,
                'status' => Payment::APPROVED,
                'paid_on' => Month::today()->toDateString(),
                'submitted_by' => $by->id,
                'reviewed_by' => $by->id,
                'reviewed_at' => now(),
                'receipt_no' => $this->nextReceiptNo($enrolment->teacher_id),
            ]);
            $this->writeLines($payment, $lines);
            $this->markMonthsPaid($payment->load('lines'), $by);

            return $payment;
        });

        AuditLogger::log('payment.cash', $payment, ['months' => $months, 'amount' => $amount, 'receipt' => $payment->receipt_no]);

        return $payment;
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

    /**
     * @param  array<int, list<string>>  $picked
     * @return list<array{enrolment: Enrolment, months: list<string>, amount: float}>
     */
    private function checkLines(Student $student, array $picked): array
    {
        $lines = [];

        foreach ($picked as $enrolmentId => $months) {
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

            $lines[] = ['enrolment' => $enrolment, 'months' => $months, 'amount' => $enrolment->feeAmount() * count($months)];
        }

        if ($lines === []) {
            throw ValidationException::withMessages(['months' => __('Pick the months you paid for.')]);
        }

        return $lines;
    }

    /**
     * @param  list<array{enrolment: Enrolment, months: list<string>, amount: float}>  $lines
     */
    private function writeLines(Payment $payment, array $lines): void
    {
        foreach ($lines as $line) {
            $payment->lines()->create([
                'teacher_id' => $payment->teacher_id,
                'enrolment_id' => $line['enrolment']->id,
                'offering_id' => $line['enrolment']->offering_id,
                'months' => $line['months'],
                'amount' => $line['amount'],
            ]);
        }
    }

    private function markMonthsPaid(Payment $payment, User $by): void
    {
        foreach ($payment->lines()->get() as $line) {
            foreach ($line->months as $month) {
                $period = PaymentPeriod::query()->firstOrNew(['enrolment_id' => $line->enrolment_id, 'month' => $month]);

                if (! $period->exists) {
                    $period->fill([
                        'teacher_id' => $payment->teacher_id, 'source' => PaymentPeriod::SOURCE_PAYMENT,
                        'payment_id' => $payment->id, 'granted_by' => $by->id,
                    ])->save();
                }
            }
        }
    }

    /**
     * R-000001, R-000002, … per site.
     */
    private function nextReceiptNo(int $siteId): string
    {
        $last = Payment::query()->withoutGlobalScopes()->where('teacher_id', $siteId)->whereNotNull('receipt_no')
            ->lockForUpdate()->orderByDesc('id')->value('receipt_no');

        return sprintf('R-%06d', $last ? ((int) substr($last, 2)) + 1 : 1);
    }
}
