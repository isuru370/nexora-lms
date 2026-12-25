<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\MassPrunable;
use Illuminate\Database\Eloquent\Model;

/**
 * A one-time code sent by SMS or email. Not tenant-scoped through the trait
 * (codes are looked up by OtpService with the site id given explicitly).
 */
#[Fillable(['teacher_id', 'channel', 'destination', 'purpose', 'code_hash', 'attempts', 'expires_at', 'used_at'])]
class VerificationCode extends Model
{
    use MassPrunable;

    /**
     * Codes older than 7 days are deleted every day (model:prune).
     *
     * @return Builder<self>
     */
    public function prunable(): Builder
    {
        return static::query()->where('created_at', '<', now()->subDays(7));
    }

    public const SMS = 'sms';

    public const EMAIL = 'email';

    public const REGISTER = 'register';

    public const RESET = 'reset';

    protected function casts(): array
    {
        return [
            'attempts' => 'integer',
            'expires_at' => 'datetime',
            'used_at' => 'datetime',
        ];
    }
}
