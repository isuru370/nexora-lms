<?php

namespace App\Models;

use App\Tenancy\BelongsToTeacher;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * A kind of other income taken at the office (ID card, certificate…).
 */
#[Fillable(['teacher_id', 'name', 'default_amount', 'is_active', 'sort'])]
class IncomeType extends Model
{
    use BelongsToTeacher;

    public const DEFAULTS = ['ID card', 'Certificate', 'Donation', 'Other'];

    /**
     * A new site starts with a few kinds.
     */
    public static function ensureDefaults(): void
    {
        if (! self::query()->exists()) {
            foreach (self::DEFAULTS as $i => $name) {
                self::create(['name' => $name, 'sort' => $i, 'is_active' => true]);
            }
        }
    }

    protected function casts(): array
    {
        return ['default_amount' => 'decimal:2', 'is_active' => 'boolean', 'sort' => 'integer'];
    }
}
