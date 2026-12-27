<?php

namespace App\Models;

use App\Tenancy\BelongsToTeacher;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One receipt line, split between the class's teacher and the institute
 * with the % of the moment the receipt was made.
 */
#[Fillable(['teacher_id', 'receipt_id', 'payment_line_id', 'kind', 'offering_id', 'instructor_id', 'month', 'amount',
    'teacher_pct', 'teacher_amount', 'institute_amount', 'voided_at'])]
class IncomeSplit extends Model
{
    use BelongsToTeacher;

    protected function casts(): array
    {
        return ['amount' => 'decimal:2', 'teacher_pct' => 'decimal:2', 'teacher_amount' => 'decimal:2', 'institute_amount' => 'decimal:2', 'voided_at' => 'datetime'];
    }

    public function offering(): BelongsTo
    {
        return $this->belongsTo(Offering::class);
    }

    public function instructor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'instructor_id');
    }

    public function scopeValid(Builder $query): void
    {
        $query->whereNull('voided_at');
    }
}
