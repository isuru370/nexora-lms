<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * Platform-wide settings the Super Admin changes: 'pricing' and 'terms'.
 */
#[Fillable(['key', 'value'])]
class PlatformSetting extends Model
{
    protected $primaryKey = 'key';

    public $incrementing = false;

    protected $keyType = 'string';

    protected function casts(): array
    {
        return ['value' => 'array'];
    }

    /**
     * @return array<string, mixed>
     */
    public static function read(string $key, array $default = []): array
    {
        return [...$default, ...(self::query()->find($key)?->value ?? [])];
    }

    public static function write(string $key, array $value): void
    {
        self::query()->updateOrCreate(['key' => $key], ['value' => $value]);
    }

    /**
     * @return array{tiers: list<array{from: int, price: int|float}>, yearly_discount: int, trial_days: int, grace_days: int, bank_details: string}
     */
    public static function pricing(): array
    {
        $p = self::read('pricing', [
            'tiers' => [['from' => 1, 'price' => 2900], ['from' => 100, 'price' => 4900], ['from' => 500, 'price' => 6900], ['from' => 1000, 'price' => 9900]],
            'yearly_discount' => 10, 'trial_days' => 14, 'grace_days' => 7, 'bank_details' => '',
        ]);
        $p['tiers'] = collect($p['tiers'])->sortBy('from')->values()->all();

        return $p;
    }

    /**
     * Version 0 = no terms published yet: nobody has to agree.
     *
     * @return array{version: int, text: string, published_at: ?string}
     */
    public static function terms(): array
    {
        return self::read('terms', ['version' => 0, 'text' => '', 'published_at' => null]);
    }
}
