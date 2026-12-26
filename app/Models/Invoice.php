<?php

namespace App\Models;

use App\Support\Money;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A bill from the platform to a site, for one month or one year.
 * Not tenant-scoped: the Super Admin sees all; a site sees its own.
 */
#[Fillable(['teacher_id', 'number', 'period_from', 'period_to', 'cycle', 'students_count', 'tier_label',
    'base_amount', 'discount_percent', 'amount', 'status', 'paid_at', 'paid_ref', 'note', 'created_by'])]
class Invoice extends Model
{
    protected function casts(): array
    {
        return [
            'period_from' => 'date', 'period_to' => 'date', 'paid_at' => 'datetime',
            'base_amount' => 'decimal:2', 'amount' => 'decimal:2', 'students_count' => 'integer', 'discount_percent' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<Teacher, $this>
     */
    public function site(): BelongsTo
    {
        return $this->belongsTo(Teacher::class, 'teacher_id');
    }

    public function isPaid(): bool
    {
        return $this->status === 'paid';
    }

    public function amountLabel(): string
    {
        return Money::lkr($this->amount);
    }

    public function periodLabel(): string
    {
        return $this->period_from->format('d M Y').' – '.$this->period_to->format('d M Y');
    }
}
