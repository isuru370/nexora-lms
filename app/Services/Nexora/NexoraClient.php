<?php

namespace App\Services\Nexora;

use App\Models\Teacher;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * Reads an institute's Nexora (physical classes) system. Read only:
 * GET {nexora_url}/api/lms/teachers with the site's key (Nexora feature "lms").
 */
class NexoraClient
{
    /**
     * @return list<array{id: int, custom_id: ?string, name: string, initials: ?string, mobile: ?string, email: ?string, qualifications: ?string, experience: ?string, subjects: list<string>, is_active: bool}>
     */
    public function teachers(Teacher $site): array
    {
        return $this->fetch((string) $site->nexora_url, (string) $site->nexora_key);
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function fetch(string $url, string $key): array
    {
        if ($url === '' || $key === '') {
            throw new RuntimeException(__('Add the Nexora link and key first (Settings → Teachers).'));
        }

        try {
            $res = Http::acceptJson()->timeout(15)->connectTimeout(5)
                ->withHeaders(['X-Lms-Key' => $key])
                ->get(rtrim($url, '/').'/api/lms/teachers');
        } catch (ConnectionException) {
            throw new RuntimeException(__('Nexora could not be reached at :url. Is the link right, and is it running?', ['url' => $url]));
        }

        if ($res->status() === 404) {
            throw new RuntimeException(__('Nexora said no: the key is wrong, or the "lms" feature is off there.'));
        }
        if (! $res->successful() || ! is_array($res->json('data'))) {
            throw new RuntimeException(__('Nexora answered with an error (:code).', ['code' => $res->status()]));
        }

        return array_values(array_filter(array_map(fn ($t) => is_array($t) && isset($t['id'], $t['name']) ? [
            'id' => (int) $t['id'],
            'custom_id' => isset($t['custom_id']) ? (string) $t['custom_id'] : null,
            'name' => trim((string) $t['name']),
            'initials' => $t['initials'] ?? null,
            'mobile' => $t['mobile'] ?? null,
            'email' => isset($t['email']) ? strtolower(trim((string) $t['email'])) : null,
            'qualifications' => $t['qualifications'] ?? null,
            'experience' => $t['experience'] ?? null,
            'subjects' => array_values(array_filter(array_map('strval', (array) ($t['subjects'] ?? [])))),
            'is_active' => (bool) ($t['is_active'] ?? true),
        ] : null, $res->json('data'))));
    }
}
