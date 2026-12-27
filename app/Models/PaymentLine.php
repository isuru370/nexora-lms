<?php

namespace App\Models;

use App\Support\Money;
use App\Support\Month;
use App\Tenancy\BelongsToTeacher;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One class on a slip: its months and amount.
 */
#[Fillable(['teacher_id', 'payment_id', 'enrolment_id', 'offering_id', 'months', 'amount'])]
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

    public function amountLabel(): string
    {
        return Money::lkr($this->amount);
    }

    public function monthsLabel(): string
    {
        return collect($this->months)->sort()->map(fn (string $m) => Month::label($m))->implode(', ');
    }
}
