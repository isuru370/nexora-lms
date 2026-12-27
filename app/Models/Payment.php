<?php

namespace App\Models;

use App\Support\Money;
use App\Tenancy\BelongsToTeacher;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * A class fee payment: one slip (checked by the owner / assistants) or
 * cash, for one or more classes (its lines).
 */
#[Fillable(['teacher_id', 'student_id', 'payer_name', 'note', 'method', 'amount', 'status',
    'slip_path', 'paid_on', 'bank_ref', 'reject_reason', 'receipt_no', 'submitted_by', 'reviewed_by', 'reviewed_at'])]
class Payment extends Model
{
    use BelongsToTeacher;

    public const PENDING = 'pending';

    public const APPROVED = 'approved';

    public const REJECTED = 'rejected';

    /** An approved payment whose receipt was voided. */
    public const VOID = 'void';

    /** Months a student may pay at once, for each class. */
    public const MAX_MONTHS = 3;

    protected function casts(): array
    {
        return ['amount' => 'decimal:2', 'paid_on' => 'date', 'reviewed_at' => 'datetime'];
    }

    /**
     * @return HasMany<PaymentLine, $this>
     */
    public function lines(): HasMany
    {
        return $this->hasMany(PaymentLine::class)->orderBy('id');
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class)->withTrashed();
    }

    /**
     * @return HasOne<Receipt, $this>
     */
    public function receipt(): HasOne
    {
        return $this->hasOne(Receipt::class);
    }

    public function payerName(): string
    {
        return $this->student?->user?->name ?? $this->payer_name ?? '—';
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    public function scopePending(Builder $query): void
    {
        $query->where('status', self::PENDING);
    }

    /**
     * Payments with a line in one of these classes.
     *
     * @param  iterable<int>  $offeringIds
     */
    public function scopeForClasses(Builder $query, iterable $offeringIds): void
    {
        $query->whereHas('lines', fn ($q) => $q->whereIn('offering_id', collect($offeringIds)->all()));
    }

    public function isPending(): bool
    {
        return $this->status === self::PENDING;
    }

    public function isApproved(): bool
    {
        return $this->status === self::APPROVED;
    }

    public function amountLabel(): string
    {
        return Money::lkr($this->amount);
    }

    /**
     * "Chemistry (January) · Physics (January, February)".
     */
    public function summary(): string
    {
        return $this->lines->map(fn (PaymentLine $l) => $l->title())->implode(' · ');
    }

    public function slipIsPdf(): bool
    {
        return $this->slip_path !== null && str_ends_with(strtolower($this->slip_path), '.pdf');
    }
}
