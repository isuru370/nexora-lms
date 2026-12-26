<?php

namespace App\Services\Zoom;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

/**
 * The few Zoom API calls NexoraLMS needs: a Server-to-Server OAuth token,
 * and create / update / delete a meeting.
 */
class ZoomClient
{
    private const TOKEN_URL = 'https://zoom.us/oauth/token';

    private const API = 'https://api.zoom.us/v2';

    /**
     * Who the keys belong to: proves they work.
     *
     * @return array{email: string, name: string}
     */
    public function me(ZoomCredentials $keys): array
    {
        $user = $this->send($keys, fn (PendingRequest $http) => $http->get(self::API.'/users/me'))->json();

        return ['email' => (string) ($user['email'] ?? ''), 'name' => trim(($user['first_name'] ?? '').' '.($user['last_name'] ?? ''))];
    }

    /**
     * @param  array<string, mixed>  $meeting
     * @return array{id: string, join_url: string, password: ?string}
     */
    public function createMeeting(ZoomCredentials $keys, string $host, array $meeting): array
    {
        $data = $this->send($keys, fn (PendingRequest $http) => $http->post(self::API.'/users/'.rawurlencode($host).'/meetings', $meeting))->json();

        return [
            'id' => (string) $data['id'],
            'join_url' => (string) $data['join_url'],
            'password' => isset($data['password']) ? (string) $data['password'] : null,
        ];
    }

    /**
     * @param  array<string, mixed>  $changes
     */
    public function updateMeeting(ZoomCredentials $keys, string $meetingId, array $changes): void
    {
        $this->send($keys, fn (PendingRequest $http) => $http->patch(self::API.'/meetings/'.rawurlencode($meetingId), $changes));
    }

    /**
     * The host's link to start the meeting. Zoom makes it short-lived,
     * so it is asked for at the moment the teacher presses Start.
     */
    public function startUrl(ZoomCredentials $keys, string $meetingId): string
    {
        $data = $this->send($keys, fn (PendingRequest $http) => $http->get(self::API.'/meetings/'.rawurlencode($meetingId)))->json();

        return (string) ($data['start_url'] ?? '');
    }

    /**
     * Already gone on Zoom counts as done.
     */
    public function deleteMeeting(ZoomCredentials $keys, string $meetingId): void
    {
        $this->send($keys, fn (PendingRequest $http) => $http->delete(self::API.'/meetings/'.rawurlencode($meetingId)), allowNotFound: true);
    }

    /**
     * @param  callable(PendingRequest): Response  $call
     */
    private function send(ZoomCredentials $keys, callable $call, bool $allowNotFound = false, bool $retried = false): Response
    {
        try {
            $response = $call(Http::withToken($this->token($keys))->acceptJson()->asJson()->timeout(15));
        } catch (ConnectionException) {
            throw new ZoomException(__('Zoom could not be reached. Check the internet connection and try again.'));
        }

        // An old token: get a new one once.
        if ($response->status() === 401 && ! $retried) {
            Cache::forget($keys->cacheKey());

            return $this->send($keys, $call, $allowNotFound, true);
        }

        if ($response->status() === 404 && $allowNotFound) {
            return $response;
        }

        if ($response->failed()) {
            throw new ZoomException($this->explain($response));
        }

        return $response;
    }

    private function token(ZoomCredentials $keys): string
    {
        $cached = Cache::get($keys->cacheKey());

        if (is_string($cached) && $cached !== '') {
            return $cached;
        }

        try {
            $response = Http::asForm()->withBasicAuth($keys->clientId, $keys->clientSecret)->timeout(15)
                ->post(self::TOKEN_URL.'?grant_type=account_credentials&account_id='.rawurlencode($keys->accountId));
        } catch (ConnectionException) {
            throw new ZoomException(__('Zoom could not be reached. Check the internet connection and try again.'));
        }

        if ($response->failed() || ! $response->json('access_token')) {
            throw new ZoomException(__('Zoom did not accept these keys. Check the Account ID, Client ID and Client Secret, and that the app is activated.'));
        }

        $token = (string) $response->json('access_token');
        Cache::put($keys->cacheKey(), $token, max(60, (int) $response->json('expires_in', 3600) - 300));

        return $token;
    }

    private function explain(Response $response): string
    {
        $code = (int) $response->json('code');
        $message = (string) $response->json('message', '');

        return match (true) {
            $response->status() === 400 && str_contains(strtolower($message), 'scope') => __('The Zoom app is missing a scope: :message', ['message' => $message]),
            $code === 1001 => __('This Zoom user does not exist in the Zoom account. Check the teacher\'s Zoom email.'),
            $code === 3001 => __('This meeting is not on Zoom any more.'),
            $response->status() === 429 => __('Zoom says too many requests. Try again later.'),
            default => __('Zoom said: :message', ['message' => $message !== '' ? $message : 'HTTP '.$response->status()]),
        };
    }
}
