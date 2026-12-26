<?php

namespace App\Models;

use App\Support\Money;
use App\Tenancy\BelongsToTeacher;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Another fee of a class, which the owner or an assistant can give a
 * student instead of the class fee. Amount 0 is a free card: every month
 * is open without paying.
 */
#[Fillable(['teacher_id', 'offering_id', 'name', 'amount', 'sort'])]
class OfferingFee extends Model
{
    use BelongsToTeacher;

    protected function casts(): array
    {
        return ['amount' => 'decimal:2', 'sort' => 'integer'];
    }

    /**
     * @return BelongsTo<Offering, $this>
     */
    public function offering(): BelongsTo
    {
        return $this->belongsTo(Offering::class);
    }

    public function isFreeCard(): bool
    {
        return (float) $this->amount <= 0;
    }

    public function label(): string
    {
        return $this->name.' · '.($this->isFreeCard() ? __('Free card') : Money::lkr($this->amount));
    }
}
