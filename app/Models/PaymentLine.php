<?php

namespace App\Models;

use App\Support\Money;
use App\Support\Month;
use App\Tenancy\BelongsToTeacher;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One thing on a payment: a class's months (class_fee), the admission fee,
 * a class extra (item: seminar, tute…) or other income.
 */
#[Fillable(['teacher_id', 'payment_id', 'kind', 'enrolment_id', 'offering_id', 'offering_item_id', 'income_type_id', 'label', 'months', 'amount'])]
class PaymentLine extends Model
{
    use BelongsToTeacher;

    protected function casts(): array
    {
        return ['months' => 'array', 'amount' => 'decimal:2'];
    }

    public function payment(): BelongsTo
    {
        return $this->belongsTo(Payment::class);
    }

    public function enrolment(): BelongsTo
    {
        return $this->belongsTo(Enrolment::class);
    }

    public function offering(): BelongsTo
    {
        return $this->belongsTo(Offering::class);
    }

    public const CLASS_FEE = 'class_fee';

    public const ADMISSION = 'admission';

    public const ITEM = 'item';

    public const INCOME = 'income';

    public function item(): BelongsTo
    {
        return $this->belongsTo(OfferingItem::class, 'offering_item_id');
    }

    /**
     * "Chemistry · January, February", "Admission fee", "Chemistry · Seminar".
     */
    public function title(): string
    {
        return match ($this->kind) {
            self::CLASS_FEE => trim(($this->offering?->title ?? '—').' · '.$this->monthsLabel()),
            self::ADMISSION => __('Admission fee'),
            self::ITEM => ($this->offering?->title ? $this->offering->title.' · ' : '').($this->label ?? __('Extra')),
            default => $this->label ?? __('Other'),
        };
    }

    public function amountLabel(): string
    {
        return Money::lkr($this->amount);
    }

    public function monthsLabel(): string
    {
        return collect($this->months ?? [])->sort()->map(fn (string $m) => Month::label($m))->implode(', ');
    }
}
