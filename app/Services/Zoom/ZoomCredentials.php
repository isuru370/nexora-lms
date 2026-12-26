<?php

namespace App\Services\Zoom;

use App\Enums\Role;
use App\Models\LiveSession;
use App\Models\Offering;
use App\Models\Teacher;
use App\Models\User;

/**
 * One set of Zoom keys: a site's (Settings -> Zoom), or, when an institute
 * lets teachers use their own Zoom account, a teacher's (My Zoom). Only
 * when APP_ENV=local and the site has none, the site's come from ZOOM_* in .env.
 */
final class ZoomCredentials
{
    public function __construct(
        public readonly string $accountId,
        public readonly string $clientId,
        public readonly string $clientSecret,
        public readonly ?string $webhookSecret,
        public readonly bool $fromEnv = false,
        public readonly ?int $userId = null, // null = the site's keys
    ) {}

    /**
     * The site's keys.
     */
    public static function for(Teacher $site): ?self
    {
        if ($site->zoom_account_id && $site->zoom_client_id && $site->zoom_client_secret) {
            return new self($site->zoom_account_id, $site->zoom_client_id, $site->zoom_client_secret, $site->zoom_webhook_secret);
        }

        $env = config('nexora.zoom.local_fallback');

        if (app()->environment('local') && ! empty($env['account_id']) && ! empty($env['client_id']) && ! empty($env['client_secret'])) {
            return new self($env['account_id'], $env['client_id'], $env['client_secret'], $env['webhook_secret'] ?: null, true);
        }

        return null;
    }

    /**
     * A teacher's own keys (no .env fallback).
     */
    public static function forUser(User $user): ?self
    {
        if ($user->zoom_account_id && $user->zoom_client_id && $user->zoom_client_secret) {
            return new self($user->zoom_account_id, $user->zoom_client_id, $user->zoom_client_secret, $user->zoom_webhook_secret, userId: $user->id);
        }

        return null;
    }

    /**
     * Keys for new meetings of this class: in "own" mode the class's
     * teacher's keys if they added them, else the site's.
     */
    public static function forOffering(Offering $offering): ?self
    {
        $site = $offering->teacher()->firstOrFail();

        if ($site->zoomMode() === 'own' && $offering->instructor_id) {
            $instructor = $offering->instructor ?? User::query()->find($offering->instructor_id);

            if ($instructor && $instructor->role === Role::Instructor && ($own = self::forUser($instructor))) {
                return $own;
            }
        }

        return self::for($site);
    }

    /**
     * Keys of the account an existing meeting is on (it is changed and
     * deleted there); for a day with no meeting, the class's keys.
     */
    public static function forSession(LiveSession $session): ?self
    {
        if ($session->zoom_managed && $session->zoom_meeting_id) {
            if ($session->zoom_user_id) {
                $user = User::query()->find($session->zoom_user_id);

                return $user ? self::forUser($user) : null;
            }

            return self::for($session->offering->teacher()->firstOrFail());
        }

        return self::forOffering($session->offering);
    }

    /**
     * A cache key that changes when the keys change (no secret in it).
     */
    public function cacheKey(): string
    {
        return 'zoom-token:'.hash('sha256', $this->accountId.'|'.$this->clientId.'|'.$this->clientSecret);
    }
}
