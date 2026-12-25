<?php

namespace App\Http\Controllers\Manage\Concerns;

use App\Models\Offering;
use App\Models\User;

/**
 * An institute teacher may only open their own classes. Another teacher's
 * class answers 404, as if it did not exist.
 */
trait ChecksOfferingAccess
{
    protected function ensureManageable(Offering $offering): void
    {
        /** @var User $user */
        $user = auth()->user();

        abort_unless($offering->isManageableBy($user), 404);
    }
}
