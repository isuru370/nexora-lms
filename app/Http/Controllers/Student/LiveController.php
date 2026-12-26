<?php

namespace App\Http\Controllers\Student;

use App\Enums\EnrolmentStatus;
use App\Http\Controllers\Controller;
use App\Models\Enrolment;
use App\Models\LiveAttendance;
use App\Models\LiveSession;
use App\Services\Access\AccessDecision;
use App\Services\Access\AccessService;
use App\Support\CurrentStudent;
use App\Support\Month;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/**
 * Student live classes: the coming days of my classes, and the Join button.
 * The Zoom link is never put in a page; Join checks access, notes
 * attendance, then sends the student to Zoom.
 */
class LiveController extends Controller
{
    public function index(AccessService $access): View
    {
        return view('student.live', ['sessions' => self::upcoming($access, 40)]);
    }

    public function join(LiveSession $session, AccessService $access): RedirectResponse
    {
        $student = CurrentStudent::get();
        $session->load('offering');

        if (! $session->isJoinable()) {
            return back()->with('status', $session->cancelled_at
                ? __('This class was cancelled.')
                : __('You can join from :minutes minutes before the start.', ['minutes' => LiveSession::JOIN_EARLY_MINUTES]));
        }

        $decision = $access->canJoin($student, $session);

        if (! $decision->allowed) {
            return redirect()->route('tenant.offerings.show', $session->offering)->with('status', $decision->message());
        }

        if (! $session->zoom_join_url) {
            return back()->with('status', __('The teacher has not added the Zoom link yet. Try again in a minute.'));
        }

        DB::transaction(function () use ($session, $student): void {
            $attendance = LiveAttendance::query()->lockForUpdate()
                ->firstOrNew(['live_session_id' => $session->id, 'student_id' => $student->id]);
            $now = now();
            $attendance->exists
                ? $attendance->fill(['last_joined_at' => $now, 'joins' => $attendance->joins + 1])
                : $attendance->fill(['first_joined_at' => $now, 'last_joined_at' => $now, 'joins' => 1]);
            $attendance->save();
        });

        return redirect()->away($session->zoom_join_url);
    }

    /**
     * The coming class days of my active classes, with whether I may join.
     *
     * @return Collection<int, array{session: LiveSession, allowed: bool, message: ?string, joinable: bool}>
     */
    public static function upcoming(AccessService $access, int $limit): Collection
    {
        $student = CurrentStudent::get();

        $offeringIds = Enrolment::query()->where('student_id', $student?->id)
            ->where('status', EnrolmentStatus::Active->value)->pluck('offering_id');

        return LiveSession::query()->whereIn('offering_id', $offeringIds)
            ->where('ends_at', '>', CarbonImmutable::now())
            ->where('starts_at', '<', CarbonImmutable::now()->addDays(60))
            ->with('offering.instructor')
            ->orderBy('starts_at')->limit($limit)->get()
            ->map(function (LiveSession $session) use ($access, $student) {
                $decision = $access->canJoin($student, $session);

                return [
                    'session' => $session,
                    'allowed' => $decision->allowed,
                    'message' => $decision->reason === AccessDecision::UNPAID_MONTH
                        ? __('Pay for :month to join.', ['month' => Month::name($session->month())])
                        : $decision->message(),
                    'joinable' => $session->isJoinable(),
                ];
            });
    }
}
