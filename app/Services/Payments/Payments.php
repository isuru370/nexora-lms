<?php

namespace App\Services\Payments;

use App\Models\Enrolment;
use App\Models\Payment;
use App\Models\PaymentPeriod;
use App\Models\User;
use App\Support\AuditLogger;
use App\Support\Month;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

/**
 * Class fee payments (monthly classes):
 *
 *   student: pick up to 3 months -> pay into the site's bank -> upload the slip -> pending
 *   staff:   approve (the months become paid, a receipt number) or reject (with a reason)
 *   staff:   or take cash (approved at once)
 *
 * A pending slip does not open the class. Slips are kept on the private disk.
 */
class Payments
{
    public const DISK = 'local';

    /**
     * Months this student can pay now: last month, this month and the next
     * two, inside the class's dates, not already paid / free / waiting.
     *
     * @return list<string>
     */
    public function payableMonths(Enrolment $enrolment): array
    {
        $offering = $enrolment->offering;
        $current = Month::current();
        $window = [Month::previous($current), $current, Month::next($current), Month::next(Month::next($current))];

        $taken = PaymentPeriod::query()->where('enrolment_id', $enrolment->id)->whereIn('month', $window)->pluck('month')->all();
        $waiting = Payment::query()->where('enrolment_id', $enrolment->id)->pending()->pluck('months')->flatten()->all();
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
     * @param  list<string>  $months
     */
    public function submitSlip(Enrolment $enrolment, array $months, UploadedFile $slip, ?string $paidOn, ?string $ref, User $by): Payment
    {
        $months = $this->checkMonths($enrolment, $months);
        $path = $slip->store('payments/'.$enrolment->teacher_id, self::DISK);

        $payment = Payment::create([
            'teacher_id' => $enrolment->teacher_id,
            'enrolment_id' => $enrolment->id,
            'student_id' => $enrolment->student_id,
            'offering_id' => $enrolment->offering_id,
            'method' => 'slip',
            'months' => $months,
            'amount' => $enrolment->feeAmount() * count($months),
            'status' => Payment::PENDING,
            'slip_path' => $path,
            'paid_on' => $paidOn,
            'bank_ref' => $ref,
            'submitted_by' => $by->id,
        ]);
        AuditLogger::log('payment.slip_sent', $payment, ['months' => $months, 'amount' => (float) $payment->amount]);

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
     * Cash taken by staff: approved at once.
     *
     * @param  list<string>  $months
     */
    public function recordCash(Enrolment $enrolment, array $months, float $amount, User $by): Payment
    {
        $months = $this->checkMonths($enrolment, $months);

        $payment = DB::transaction(function () use ($enrolment, $months, $amount, $by) {
            $payment = Payment::create([
                'teacher_id' => $enrolment->teacher_id,
                'enrolment_id' => $enrolment->id,
                'student_id' => $enrolment->student_id,
                'offering_id' => $enrolment->offering_id,
                'method' => 'cash',
                'months' => $months,
                'amount' => $amount,
                'status' => Payment::APPROVED,
                'paid_on' => Month::today()->toDateString(),
                'submitted_by' => $by->id,
                'reviewed_by' => $by->id,
                'reviewed_at' => now(),
                'receipt_no' => $this->nextReceiptNo($enrolment->teacher_id),
            ]);
            $this->markMonthsPaid($payment, $by);

            return $payment;
        });
        AuditLogger::log('payment.cash', $payment, ['months' => $months, 'amount' => $amount, 'receipt' => $payment->receipt_no]);

        return $payment;
    }

    /**
     * The slip's bytes, for the student who sent it and staff who may see payments.
     */
    public function slip(Payment $payment): ?string
    {
        return $payment->slip_path && Storage::disk(self::DISK)->exists($payment->slip_path)
            ? Storage::disk(self::DISK)->path($payment->slip_path)
            : null;
    }

    /**
     * @param  list<string>  $months
     * @return list<string>
     */
    private function checkMonths(Enrolment $enrolment, array $months): array
    {
        $months = array_values(array_unique($months));
        sort($months);

        if ($enrolment->offering->isCourse() || $enrolment->isFree()) {
            throw ValidationException::withMessages(['months' => __('Nothing to pay for this class.')]);
        }

        if ($months === [] || count($months) > Payment::MAX_MONTHS) {
            throw ValidationException::withMessages(['months' => __('Pick 1 to :max months.', ['max' => Payment::MAX_MONTHS])]);
        }

        $open = $this->payableMonths($enrolment);
        if (array_diff($months, $open) !== []) {
            throw ValidationException::withMessages(['months' => __('One of these months is already paid, free or waiting to be checked.')]);
        }

        return $months;
    }

    private function markMonthsPaid(Payment $payment, User $by): void
    {
        foreach ($payment->months as $month) {
            $period = PaymentPeriod::query()->firstOrNew(['enrolment_id' => $payment->enrolment_id, 'month' => $month]);

            if (! $period->exists) {
                $period->fill([
                    'teacher_id' => $payment->teacher_id, 'source' => PaymentPeriod::SOURCE_PAYMENT,
                    'payment_id' => $payment->id, 'granted_by' => $by->id,
                ])->save();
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
