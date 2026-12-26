<?php

namespace App\Services\Zoom;

use App\Enums\Role;
use App\Models\LiveSession;
use App\Models\Teacher;
use App\Models\User;
use Illuminate\Support\Str;

/**
 * Keeps Zoom in step with class days.
 *
 *  - A day with no Zoom link of its own gets a Zoom meeting, 14 days before
 *    the class (zoom:prepare), or at once with "Create Zoom now".
 *  - A meeting NexoraLMS made (zoom_managed) follows the day: new time ->
 *    updated, cancelled or removed -> deleted.
 *  - A link pasted by hand is never touched.
 *
 * A Zoom error never stops the day from being saved: it is written on the
 * day (zoom_sync = failed) so staff see it and can retry.
 */
class ZoomSync
{
    public function __construct(private ZoomClient $zoom) {}

    public function canUse(Teacher $site): bool
    {
        return ZoomCredentials::for($site) !== null;
    }

    /**
     * Make the meeting if the day needs one. Returns false if Zoom failed.
     */
    public function ensure(LiveSession $session): bool
    {
        if ($session->cancelled_at !== null || $session->ends_at->isPast()) {
            return true;
        }

        if ($session->zoom_join_url && ! ($session->zoom_managed && $session->zoom_sync === 'failed')) {
            return true; // has a link (pasted, or made already)
        }

        return $this->attempt($session, function (ZoomCredentials $keys) use ($session) {
            $meeting = $this->zoom->createMeeting($keys, $this->host($session), $this->payload($session) + [
                'password' => Str::upper(Str::random(6)),
                'settings' => $this->settings(),
            ]);

            $session->forceFill([
                'zoom_join_url' => $meeting['join_url'],
                'zoom_meeting_id' => $meeting['id'],
                'zoom_passcode' => $meeting['password'],
                'zoom_managed' => true,
            ]);
        });
    }

    /**
     * After the day's time or title changed.
     */
    public function update(LiveSession $session): bool
    {
        if (! $session->zoom_managed || ! $session->zoom_meeting_id) {
            return true;
        }

        if ($session->cancelled_at !== null) {
            return $this->delete($session);
        }

        return $this->attempt($session, fn (ZoomCredentials $keys) => $this->zoom->updateMeeting($keys, $session->zoom_meeting_id, $this->payload($session)));
    }

    /**
     * Before the day is cancelled or removed. The day forgets the meeting,
     * so putting it back on makes a new one.
     */
    public function delete(LiveSession $session): bool
    {
        if (! $session->zoom_managed || ! $session->zoom_meeting_id) {
            return true;
        }

        return $this->attempt($session, function (ZoomCredentials $keys) use ($session) {
            $this->zoom->deleteMeeting($keys, $session->zoom_meeting_id);

            $session->forceFill(['zoom_join_url' => null, 'zoom_meeting_id' => null, 'zoom_passcode' => null, 'zoom_managed' => false]);
        });
    }

    /**
     * Where the Start button goes: Zoom's host link for a meeting we made,
     * else the join link (the teacher signs in to Zoom as host there).
     */
    public function startUrl(LiveSession $session): ?string
    {
        $keys = ZoomCredentials::for($session->offering->teacher()->firstOrFail());

        if ($keys !== null && ! $session->zoom_join_url) {
            $this->ensure($session);
        }

        if ($keys !== null && $session->zoom_managed && $session->zoom_meeting_id) {
            try {
                $url = $this->zoom->startUrl($keys, $session->zoom_meeting_id);

                if ($url !== '') {
                    return $url;
                }
            } catch (ZoomException) {
                // fall back to the join link
            }
        }

        return $session->zoom_join_url ?: null;
    }

    /**
     * @param  callable(ZoomCredentials): void  $call
     */
    private function attempt(LiveSession $session, callable $call): bool
    {
        $keys = ZoomCredentials::for($session->offering->teacher()->firstOrFail());

        if ($keys === null) {
            return true; // no Zoom keys: links are pasted by hand
        }

        try {
            $call($keys);
            $session->forceFill(['zoom_sync' => 'ok', 'zoom_error' => null])->save();

            return true;
        } catch (ZoomException $e) {
            $session->forceFill(['zoom_sync' => 'failed', 'zoom_error' => Str::limit($e->getMessage(), 250)])->save();

            return false;
        }
    }

    /**
     * The class's teacher's Zoom email, else the owner's, else the account owner ("me").
     */
    private function host(LiveSession $session): string
    {
        $instructor = $session->offering->instructor;

        if ($instructor?->zoom_email) {
            return $instructor->zoom_email;
        }

        $owner = User::query()->where('teacher_id', $session->teacher_id)->where('role', Role::Teacher->value)->value('zoom_email');

        return $owner ?: 'me';
    }

    /**
     * @return array<string, mixed>
     */
    private function payload(LiveSession $session): array
    {
        return [
            'topic' => Str::limit($session->displayTitle(), 190, ''),
            'type' => 2, // scheduled
            'start_time' => $session->starts_at->utc()->format('Y-m-d\TH:i:s\Z'),
            'duration' => max(1, (int) $session->starts_at->diffInMinutes($session->ends_at)),
            'timezone' => config('nexora.display_timezone'),
            'agenda' => Str::limit($session->offering->title, 1900, ''),
        ];
    }

    /**
     * Join before host off, muted on entry, no waiting room, no recording.
     *
     * @return array<string, mixed>
     */
    private function settings(): array
    {
        return [
            'join_before_host' => false,
            'mute_upon_entry' => true,
            'waiting_room' => false,
            'host_video' => true,
            'participant_video' => false,
            'approval_type' => 2, // no registration
            'auto_recording' => 'none',
        ];
    }
}
