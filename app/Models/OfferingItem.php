<?php

namespace App\Models;

use App\Support\Money;
use App\Support\Month;
use App\Tenancy\BelongsToTeacher;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A class extra: a seminar, a tute pack, a paper. Each is paid once per
 * student. Online: students can pay it with a slip; otherwise office only.
 */
#[Fillable(['teacher_id', 'offering_id', 'name', 'amount', 'online', 'show_until', 'is_active', 'sort'])]
class OfferingItem extends Model
{
    use BelongsToTeacher;

    protected function casts(): array
    {
        return ['amount' => 'decimal:2', 'online' => 'boolean', 'show_until' => 'date', 'is_active' => 'boolean', 'sort' => 'integer'];
    }

    public function offering(): BelongsTo
    {
        return $this->belongsTo(Offering::class);
    }

    /**
     * Students may pay it in the app now.
     */
    public function scopePayableOnline(Builder $query): void
    {
        $query->where('is_active', true)->where('online', true)
            ->where(fn ($q) => $q->whereNull('show_until')->orWhereDate('show_until', '>=', Month::today()->toDateString()));
    }

    public function amountLabel(): string
    {
        return Money::lkr($this->amount);
    }
}
