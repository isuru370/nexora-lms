<?php

namespace App\Http\Controllers\Manage;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Manage\Concerns\ChecksOfferingAccess;
use App\Models\LiveSeries;
use App\Models\LiveSession;
use App\Models\Offering;
use App\Models\User;
use App\Services\Live\LiveRecording;
use App\Services\Live\LiveSchedule;
use App\Services\Zoom\ZoomSync;
use App\Support\AuditLogger;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Live (Zoom) classes in the teacher panel: schedules, class days,
 * attendance and recordings. Needs the "lessons" permission; an institute
 * teacher only sees their own classes.
 */
class LiveController extends Controller
{
    use ChecksOfferingAccess;

    public function __construct(private LiveSchedule $schedule) {}

    /**
     * Today's classes (of the classes I manage), the next few days, and
     * finished days with no recording yet.
     */
    public function index(): View
    {
        $offeringIds = Offering::query()->manageableBy($this->user())->pluck('id');
        $now = CarbonImmutable::now();
        $today = $now->setTimezone(config('nexora.display_timezone'));

        $todays = LiveSession::query()->whereIn('offering_id', $offeringIds)
            ->whereBetween('starts_at', [$today->startOfDay()->utc(), $today->endOfDay()->utc()])
            ->with('offering')->withCount('attendances')
            ->orderBy('starts_at')->get();

        $upcoming = LiveSession::query()->whereIn('offering_id', $offeringIds)
            ->notCancelled()->where('starts_at', '>', $today->endOfDay()->utc())
            ->with('offering')->withCount('attendances')
            ->orderBy('starts_at')->limit(5)->get();

        $needRecording = LiveSession::query()->whereIn('offering_id', $offeringIds)
            ->notCancelled()->where('ends_at', '<=', $now)->whereNull('lesson_id')
            ->whereHas('attendances')
            ->with('offering')->withCount('attendances')
            ->latest('starts_at')->limit(20)->get();

        return view('manage.live.index', compact('todays', 'upcoming', 'needRecording'));
    }

    /**
     * Old link: the schedule now lives on the class page.
     */
    public function forClass(Request $request, Offering $offering): RedirectResponse
    {
        $this->ensureManageable($offering);

        return redirect()->route('manage.classes.show', [$offering, ...$request->only('show')]);
    }

    public function createSeries(Offering $offering): View
    {
        $this->ensureManageable($offering);

        return view('manage.live.series-form', ['offering' => $offering, 'series' => new LiveSeries(['weekdays' => [5], 'start_time' => '08:00', 'end_time' => '12:00'])]);
    }

    public function storeSeries(Request $request, Offering $offering): RedirectResponse
    {
        $this->ensureManageable($offering);

        $series = $this->schedule->createSeries($offering, $this->validateSeries($request), $this->user());

        return redirect()->route('manage.classes.show', $offering)
            ->with('status', trans_choice('{1} 1 class day was added.|[2,*] :count class days were added.', $series->sessions()->count(), ['count' => $series->sessions()->count()]));
    }

    public function editSeries(LiveSeries $series): View
    {
        $this->ensureManageable($series->offering);

        return view('manage.live.series-form', [
            'offering' => $series->offering,
            'series' => $series,
            'editedAlone' => $series->sessions()->where('edited_alone', true)->where('starts_at', '>', now())->count(),
        ]);
    }

    public function updateSeries(Request $request, LiveSeries $series): RedirectResponse
    {
        $this->ensureManageable($series->offering);

        $result = $this->schedule->updateSeries($series, $this->validateSeries($request), $request->boolean('include_edited'));

        return redirect()->route('manage.classes.show', $series->offering)
            ->with('status', __('Schedule changed: :changed days from today on were updated; days already over were not touched.', ['changed' => $result['changed']])
                .($result['kept'] ? ' '.__(':kept days were kept (changed one by one, or already have attendance).', ['kept' => $result['kept']]) : ''));
    }

    public function endSeries(LiveSeries $series): RedirectResponse
    {
        $this->ensureManageable($series->offering);
        $removed = $this->schedule->endSeries($series);

        return redirect()->route('manage.classes.show', $series->offering)
            ->with('status', __(':count days still to come were removed. Days already over stay.', ['count' => $removed]));
    }

    public function createDay(Offering $offering): View
    {
        $this->ensureManageable($offering);

        return view('manage.live.day-form', ['offering' => $offering, 'session' => new LiveSession]);
    }

    public function storeDay(Request $request, Offering $offering): RedirectResponse
    {
        $this->ensureManageable($offering);
        $this->schedule->saveDay($offering, $this->validateDay($request));

        return redirect()->route('manage.classes.show', $offering)->with('status', __('Class day added.'));
    }

    public function show(LiveSession $session, LiveRecording $recording): View
    {
        $this->ensureManageable($session->offering);
        $session->loadCount('attendances')->load(['recording', 'attendances' => fn ($q) => $q->with('student.user')->orderBy('first_joined_at')]);

        return view('manage.live.show', [
            'session' => $session,
            'offering' => $session->offering,
            'audience' => $recording->audience($session),
            'showContacts' => $this->user()->seesStudentContacts(),
            'zoomReady' => app(ZoomSync::class)->canUse($session->offering->teacher()->firstOrFail()),
        ]);
    }

    public function editDay(LiveSession $session): View
    {
        $this->ensureManageable($session->offering);

        return view('manage.live.day-form', ['offering' => $session->offering, 'session' => $session]);
    }

    public function updateDay(Request $request, LiveSession $session): RedirectResponse
    {
        $this->ensureManageable($session->offering);
        $this->schedule->saveDay($session->offering, $this->validateDay($request), $session);

        return redirect()->route('manage.live.show', $session)->with('status', __('Saved.'));
    }

    public function cancel(Request $request, LiveSession $session, ZoomSync $zoom): RedirectResponse
    {
        $this->ensureManageable($session->offering);
        $data = $request->validate(['reason' => ['nullable', 'string', 'max:200']]);
        $cancel = ! $request->boolean('restore');

        if ($cancel) {
            $zoom->delete($session);
        }

        $session->update([
            'cancelled_at' => $cancel ? now() : null,
            'cancel_reason' => $cancel ? ($data['reason'] ?? null) : null,
        ]);
        AuditLogger::log($cancel ? 'live.day_cancelled' : 'live.day_restored', $session);

        if (! $cancel) {
            $this->schedule->prepareZoom($session->offering);
        }

        return back()->with('status', $cancel ? __('Class day cancelled. Students see it as cancelled.') : __('Class day is back on.'));
    }

    /**
     * "Create Zoom now" (any date), or retry after a Zoom error.
     */
    public function zoom(LiveSession $session, ZoomSync $zoom): RedirectResponse
    {
        $this->ensureManageable($session->offering);
        abort_unless($zoom->canUse($session->offering->teacher()->firstOrFail()), 404);

        $session->load('offering.instructor');
        $ok = $session->zoom_managed && $session->zoom_sync !== 'failed' ? $zoom->update($session) : $zoom->ensure($session);

        return back()->with('status', $ok
            ? __('Zoom meeting ready.')
            : __('Zoom did not work: :error', ['error' => $session->fresh()->zoom_error]));
    }

    /**
     * ▶ Start: the teacher opens Zoom as the host.
     */
    public function start(LiveSession $session, ZoomSync $zoom): RedirectResponse
    {
        $this->ensureManageable($session->offering);

        if ($session->cancelled_at !== null) {
            return back()->withErrors(['live' => __('This day was cancelled. Put it back on first.')]);
        }

        $session->load('offering.instructor');
        $url = $zoom->startUrl($session);

        if ($url === null) {
            return back()->withErrors(['live' => __('This day has no Zoom link yet. Edit the day and paste one.')]);
        }

        AuditLogger::log('live.started', $session);

        return redirect()->away($url);
    }

    public function recording(Request $request, LiveSession $session, LiveRecording $recording): RedirectResponse
    {
        $this->ensureManageable($session->offering);

        if (! $session->canHaveRecording()) {
            return back()->withErrors(['video' => __('Add the recording after the class is over.')]);
        }

        $data = $request->validate([
            'video' => ['required', 'string', 'max:300'],
            'title' => ['nullable', 'string', 'max:200'],
            'students' => ['nullable', 'array'],
            'students.*' => ['integer'],
        ]);

        $lesson = $recording->save($session, $data['video'], $data['title'] ?? null, array_map('intval', $data['students'] ?? []));

        return redirect()->route('manage.live.show', $session)->with('status', trans_choice(
            '{0} Recording saved. Nobody is ticked yet, so nobody can watch it.|{1} Recording saved: 1 student can watch it.|[2,*] Recording saved: :count students can watch it.',
            $lesson->chosenStudents()->count(),
            ['count' => $lesson->chosenStudents()->count()],
        ));
    }

    /**
     * @return array<string, mixed>
     */
    private function validateSeries(Request $request): array
    {
        return $request->validate([
            'starts_on' => ['required', 'date'],
            'ends_on' => ['required', 'date'],
            'weekdays' => ['required', 'array', 'min:1'],
            'weekdays.*' => ['integer', 'between:1,7'],
            'start_time' => ['required', 'date_format:H:i'],
            'end_time' => ['required', 'date_format:H:i'],
            ...$this->commonRules(),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function validateDay(Request $request): array
    {
        return $request->validate([
            'date' => ['required', 'date'],
            'start_time' => ['required', 'date_format:H:i'],
            'end_time' => ['required', 'date_format:H:i'],
            ...$this->commonRules(),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function commonRules(): array
    {
        return [
            'title' => ['nullable', 'string', 'max:150'],
            'zoom_join_url' => ['nullable', 'url:https', 'max:500', 'regex:~^https://([a-z0-9-]+\.)*zoom\.(us|com)/~i'],
            'zoom_meeting_id' => ['nullable', 'string', 'max:30'],
            'zoom_passcode' => ['nullable', 'string', 'max:50'],
        ];
    }

    private function user(): User
    {
        /** @var User $user */
        $user = auth()->user();

        return $user;
    }
}
