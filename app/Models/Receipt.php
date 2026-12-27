<?php

namespace App\Models;

use App\Support\Money;
use App\Tenancy\BelongsToTeacher;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A receipt: REC-00001, REC-00002… per site, one for every approved
 * payment (class fee, admission, class extra, other income). Voided, never deleted.
 */
#[Fillable(['teacher_id', 'number', 'receipt_no', 'payment_id', 'student_id', 'amount', 'method', 'issued_at', 'issued_by',
    'voided_at', 'voided_by', 'void_reason'])]
class Receipt extends Model
{
    use BelongsToTeacher;

    protected function casts(): array
    {
        return ['amount' => 'decimal:2', 'issued_at' => 'datetime', 'voided_at' => 'datetime', 'number' => 'integer'];
    }

    public static function format(int $number): string
    {
        return sprintf('REC-%05d', $number);
    }

    public function payment(): BelongsTo
    {
        return $this->belongsTo(Payment::class);
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class)->withTrashed();
    }

    public function issuer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'issued_by');
    }

    public function voider(): BelongsTo
    {
        return $this->belongsTo(User::class, 'voided_by');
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
}
