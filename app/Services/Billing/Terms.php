<?php

namespace App\Services\Billing;

use App\Models\PlatformSetting;
use App\Models\Teacher;
use App\Models\User;
use App\Support\AuditLogger;

/**
 * The owner of a site agrees to the terms (and the pricing in them):
 * who, when, from where, which version.
 */
class Terms
{
    public function accept(Teacher $site, User $owner, ?string $ip): void
    {
        $version = (int) PlatformSetting::terms()['version'];

        $site->forceFill([
            'terms_version' => $version,
            'terms_accepted_at' => now(),
            'terms_accepted_by' => $owner->id,
            'terms_accepted_ip' => $ip,
        ])->save();

        AuditLogger::log('terms.accepted', $site, ['version' => $version], $site->id);
    }
}
