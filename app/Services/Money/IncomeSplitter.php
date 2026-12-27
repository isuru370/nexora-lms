<?php

namespace App\Services\Money;

use App\Models\IncomeSplit;
use App\Models\Offering;
use App\Models\PaymentLine;
use App\Models\Receipt;
use App\Support\Month;

/**
 * Splits a new receipt's lines between the institute and each class's
 * teacher, with the class's % now. Class fees and class extras are split;
 * admission and other income go to the institute.
 */
class IncomeSplitter
{
    public function split(Receipt $receipt): void
    {
        $lines = $receipt->payment->lines()->get();
        $classes = Offering::query()->whereIn('id', $lines->pluck('offering_id')->filter()->unique())->get(['id', 'instructor_id', 'teacher_share'])->keyBy('id');
        $month = Month::of($receipt->issued_at);

        foreach ($lines as $line) {
            $class = $line->offering_id ? $classes->get($line->offering_id) : null;
            $pct = in_array($line->kind, [PaymentLine::CLASS_FEE, PaymentLine::ITEM], true) && $class?->instructor_id
                ? (float) ($class->teacher_share ?? 0) : 0.0;
            $teacher = round((float) $line->amount * $pct / 100, 2);

            IncomeSplit::create([
                'teacher_id' => $receipt->teacher_id, 'receipt_id' => $receipt->id, 'payment_line_id' => $line->id, 'kind' => $line->kind,
                'offering_id' => $line->offering_id, 'instructor_id' => $pct > 0 ? $class->instructor_id : null, 'month' => $month,
                'amount' => $line->amount, 'teacher_pct' => $pct, 'teacher_amount' => $teacher,
                // The rest, so the two always add up to the amount.
                'institute_amount' => round((float) $line->amount - $teacher, 2),
            ]);
        }
    }

    public function void(Receipt $receipt): void
    {
        IncomeSplit::query()->where('receipt_id', $receipt->id)->update(['voided_at' => now()]);
    }
}
