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
 * A class fee payment: a slip (checked by staff) or cash.
 */
#[Fillable(['teacher_id', 'enrolment_id', 'student_id', 'offering_id', 'method', 'months', 'amount', 'status',
    'slip_path', 'paid_on', 'bank_ref', 'reject_reason', 'receipt_no', 'submitted_by', 'reviewed_by', 'reviewed_at'])]
class Payment extends Model
{
    use BelongsToTeacher;

    public const PENDING = 'pending';

    public const APPROVED = 'approved';

    public const REJECTED = 'rejected';

    /** Months a student may pay at once. */
    public const MAX_MONTHS = 3;

    protected function casts(): array
    {
        return ['months' => 'array', 'amount' => 'decimal:2', 'paid_on' => 'date', 'reviewed_at' => 'datetime'];
    }

    public function enrolment(): BelongsTo
    {
        return $this->belongsTo(Enrolment::class);
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class)->withTrashed();
    }

    public function offering(): BelongsTo
    {
        return $this->belongsTo(Offering::class);
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    public function scopePending(Builder $query): void
    {
        $query->where('status', self::PENDING);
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
     * "January, February 2027".
     */
    public function monthsLabel(): string
    {
        return collect($this->months)->sort()->map(fn (string $m) => Month::label($m))->implode(', ');
    }

    public function slipIsPdf(): bool
    {
        return $this->slip_path !== null && str_ends_with(strtolower($this->slip_path), '.pdf');
    }
}
