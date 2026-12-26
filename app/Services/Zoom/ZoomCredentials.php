<?php

namespace App\Services\Zoom;

use App\Models\Teacher;

/**
 * One site's Zoom keys. Taken from the site (Settings -> Zoom); only when
 * APP_ENV=local and the site has none, from ZOOM_* in .env.
 */
final class ZoomCredentials
{
    public function __construct(
        public readonly string $accountId,
        public readonly string $clientId,
        public readonly string $clientSecret,
        public readonly ?string $webhookSecret,
        public readonly bool $fromEnv = false,
    ) {}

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
     * A cache key that changes when the keys change (no secret in it).
     */
    public function cacheKey(): string
    {
        return 'zoom-token:'.hash('sha256', $this->accountId.'|'.$this->clientId.'|'.$this->clientSecret);
    }
}
