<?php

namespace App\Models;

use App\Support\Money;
use App\Tenancy\BelongsToTeacher;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Money spent in a month (Zoom, ads, rent…). Voided, never deleted.
 */
#[Fillable(['teacher_id', 'expense_category_id', 'offering_id', 'spent_on', 'month', 'amount', 'method', 'note', 'bill_path',
    'created_by', 'voided_at', 'voided_by', 'void_reason'])]
class Expense extends Model
{
    use BelongsToTeacher;

    protected function casts(): array
    {
        return ['spent_on' => 'date', 'amount' => 'decimal:2', 'voided_at' => 'datetime'];
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(ExpenseCategory::class, 'expense_category_id');
    }

    public function offering(): BelongsTo
    {
        return $this->belongsTo(Offering::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function scopeValid(Builder $query): void
    {
        $query->whereNull('voided_at');
    }

    public function isVoid(): bool
    {
        return $this->voided_at !== null;
    }

    public function amountLabel(): string
    {
        return Money::lkr($this->amount);
    }

    public function billIsPdf(): bool
    {
        return $this->bill_path !== null && str_ends_with(strtolower($this->bill_path), '.pdf');
    }
}
