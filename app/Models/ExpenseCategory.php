<?php

namespace App\Models;

use App\Tenancy\BelongsToTeacher;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['teacher_id', 'name', 'is_active', 'sort'])]
class ExpenseCategory extends Model
{
    use BelongsToTeacher;

    public const DEFAULTS = ['Zoom', 'Ads', 'Rent', 'Electricity', 'Printing', 'Other'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean', 'sort' => 'integer'];
    }

    public static function ensureDefaults(): void
    {
        if (! self::query()->exists()) {
            foreach (self::DEFAULTS as $i => $name) {
                self::create(['name' => $name, 'sort' => $i, 'is_active' => true]);
            }
        }
    }
}
