<?php

namespace App\Http\Controllers\Tenant;

use App\Http\Controllers\Controller;
use App\Models\LiveSession;
use App\Services\Zoom\ZoomCredentials;
use App\Support\AuditLogger;
use App\Tenancy\CurrentTeacher;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Zoom event notifications for one site: https://<site>/zoom/webhook.
 *
 * Every request is checked with the site's Zoom "Secret Token": the
 * x-zm-signature header must be HMAC-SHA256 of "v0:<timestamp>:<body>",
 * and the timestamp at most 5 minutes old. Anything else answers 401.
 *
 *  endpoint.url_validation  Zoom checking the URL: answer with the token
 *  meeting.ended            mark that class day ended (it then shows
 *                           Completed, or Cancelled if nobody joined)
 */
class ZoomWebhookController extends Controller
{
    public function __invoke(Request $request, CurrentTeacher $current): JsonResponse
    {
        $site = $current->require();
        $secret = $site->zoom_webhook_secret ?: ZoomCredentials::for($site)?->webhookSecret;

        if (! $secret || ! $this->signed($request, $secret)) {
            return response()->json(['message' => 'Invalid signature.'], 401);
        }

        $event = (string) $request->input('event');

        if ($event === 'endpoint.url_validation') {
            $plain = (string) $request->input('payload.plainToken');

            return response()->json(['plainToken' => $plain, 'encryptedToken' => hash_hmac('sha256', $plain, $secret)]);
        }

        if ($event === 'meeting.ended') {
            $meetingId = (string) $request->input('payload.object.id');

            LiveSession::query()->where('zoom_meeting_id', $meetingId)->whereNull('ended_at')->get()
                ->each(function (LiveSession $session) {
                    $session->forceFill(['ended_at' => now()])->save();
                    AuditLogger::log('live.zoom_ended', $session);
                });
        }

        return response()->json(['ok' => true]);
    }

    private function signed(Request $request, string $secret): bool
    {
        $timestamp = (string) $request->header('x-zm-request-timestamp');
        $signature = (string) $request->header('x-zm-signature');

        if ($timestamp === '' || ! ctype_digit($timestamp) || abs(time() - (int) $timestamp) > 300) {
            return false;
        }

        $expected = 'v0='.hash_hmac('sha256', 'v0:'.$timestamp.':'.$request->getContent(), $secret);

        return hash_equals($expected, $signature);
    }
}
