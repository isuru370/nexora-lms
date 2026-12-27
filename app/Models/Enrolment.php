<?php

namespace App\Models;

use App\Enums\EnrolmentStatus;
use App\Tenancy\BelongsToTeacher;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['teacher_id', 'student_id', 'offering_id', 'offering_fee_id', 'status', 'enrolled_at', 'access_until'])]
class Enrolment extends Model
{
    use BelongsToTeacher;

    protected function casts(): array
    {
        return [
            'status' => EnrolmentStatus::class,
            'enrolled_at' => 'datetime',
            'access_until' => 'date',
        ];
    }

    /**
     * @return BelongsTo<Student, $this>
     */
    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }

    /**
     * The fee this student was given (null: the class fee).
     *
     * @return BelongsTo<OfferingFee, $this>
     */
    public function feeOption(): BelongsTo
    {
        return $this->belongsTo(OfferingFee::class, 'offering_fee_id');
    }

    /**
     * What this student pays a month (or once, for a course).
     */
    public function feeAmount(): float
    {
        if ($this->offering_fee_id === null) {
            return (float) $this->offering->fee;
        }

        return (float) ($this->feeOption?->amount ?? $this->offering->fee);
    }

    /**
     * A free card (or a free class): every month is open without paying.
     */
    public function isFree(): bool
    {
        return $this->feeAmount() <= 0;
    }

    /**
     * This class's lines on slips / cash payments.
     *
     * @return HasMany<PaymentLine, $this>
     */
    public function paymentLines(): HasMany
    {
        return $this->hasMany(PaymentLine::class);
    }

    /**
     * @return BelongsTo<Offering, $this>
     */
    public function offering(): BelongsTo
    {
        return $this->belongsTo(Offering::class);
    }

    /**
     * @return HasMany<PaymentPeriod, $this>
     */
    public function periods(): HasMany
    {
        return $this->hasMany(PaymentPeriod::class);
    }

    /**
     * @return HasMany<AccessOverride, $this>
     */
    public function overrides(): HasMany
    {
        return $this->hasMany(AccessOverride::class);
    }

    public function isActive(): bool
    {
        return $this->status === EnrolmentStatus::Active;
    }
}
