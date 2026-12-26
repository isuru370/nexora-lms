<?php

namespace App\Services\Zoom;

use App\Models\Teacher;
use App\Models\User;
use App\Support\AuditLogger;

/**
 * Saving, removing and testing a set of Zoom keys, the site's (Teacher)
 * or a teacher's own (User). Keys are stored encrypted; a field left
 * empty keeps the saved key; values are never logged.
 */
class ZoomKeys
{
    public const FIELDS = ['zoom_account_id', 'zoom_client_id', 'zoom_client_secret', 'zoom_webhook_secret'];

    public function __construct(private ZoomClient $zoom) {}

    /**
     * @return array<string, list<string>>
     */
    public static function rules(): array
    {
        return [
            'zoom_account_id' => ['nullable', 'string', 'max:100'],
            'zoom_client_id' => ['nullable', 'string', 'max:100'],
            'zoom_client_secret' => ['nullable', 'string', 'max:200'],
            'zoom_webhook_secret' => ['nullable', 'string', 'max:200'],
        ];
    }

    public static function has(Teacher|User $owner): bool
    {
        return $owner->zoom_account_id && $owner->zoom_client_id && $owner->zoom_client_secret;
    }

    /**
     * @param  array<string, mixed>  $data
     * @return list<string> names of the keys changed
     */
    public function save(Teacher|User $owner, array $data): array
    {
        $keys = collect($data)->only(self::FIELDS)
            ->map(fn ($v) => is_string($v) ? trim($v) : $v)->filter()->all();

        if ($keys !== []) {
            $owner->forceFill([...$keys, 'zoom_checked_at' => null])->save();
            AuditLogger::log('zoom.keys_saved', $owner, array_keys($keys));
        }

        return array_keys($keys);
    }

    public function remove(Teacher|User $owner): void
    {
        $owner->forceFill(array_fill_keys([...self::FIELDS, 'zoom_checked_at'], null))->save();
        AuditLogger::log('zoom.keys_removed', $owner);
    }

    /**
     * @return array{email: string, name: string}
     *
     * @throws ZoomException
     */
    public function test(Teacher|User $owner, ZoomCredentials $keys): array
    {
        $me = $this->zoom->me($keys);

        if (! $keys->fromEnv) {
            $owner->forceFill(['zoom_checked_at' => now()])->save();
        }

        return $me;
    }
}
