<?php

namespace App\Services\Staff;

use App\Models\User;

final class StaffResult
{
    public function __construct(
        public readonly User $user,
        public readonly string $link,
        public readonly bool $emailed,
        public readonly ?ExistingProfile $existing,
    ) {}
}
