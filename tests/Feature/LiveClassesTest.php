<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Enums\SiteKind;
use App\Models\Enrolment;
use App\Models\Lesson;
use App\Models\LiveAttendance;
use App\Models\LiveSeries;
use App\Models\LiveSession;
use App\Models\Offering;
use App\Models\Teacher;
use App\Models\User;
use App\Services\Access\AccessService;
use App\Services\Live\LiveRecording;
use App\Tenancy\CurrentTeacher;
use Carbon\CarbonImmutable;
use Carbon\CarbonPeriod;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\BuildsTenant;
use Tests\TestCase;

/**
 * Live (Zoom) classes: schedules, future-only changes, status, Join and
 * attendance, recordings for chosen students.
 */
class LiveClassesTest extends TestCase
{
    use BuildsTenant, RefreshDatabase;

    private const ZOOM = 'https://us06web.zoom.us/j/12345678901?pwd=secret';

    private Teacher $site;

    private User $admin;

    private User $nimal;

    private Offering $chemistry;

    private User $paid;

    private User $unpaid;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(CarbonImmutable::parse('2027-01-10 09:00', 'Asia/Colombo'));

        $this->site = $this->makeTeacher('apex', ownerPhone: '+94770000100');
        $this->site->update(['kind' => SiteKind::Institute]);
        $this->admin = $this->ownerOf($this->site);
        $this->nimal = User::create([
            'teacher_id' => $this->site->id, 'role' => Role::Instructor, 'name' => 'Nimal', 'phone' => '+94771110001',
            'email' => 'nimal@example.com', 'password' => 'password', 'status' => 'active', 'permissions' => ['lessons' => true, 'students' => true],
        ]);
        $this->chemistry = $this->makeOffering($this->site, ['title' => 'Chemistry 2027', 'instructor_id' => $this->nimal->id, 'fee' => 2500, 'delivery' => 'live']);
        $this->paid = $this->makeStudent($this->site, '+94712220001', 'Paid Student');
        $this->unpaid = $this->makeStudent($this->site, '+94712220002', 'Unpaid Student');
        $this->enrol($this->paid, $this->chemistry);
        $this->enrol($this->unpaid, $this->chemistry);
    }

    private function in(callable $fn): mixed
    {
        return app(CurrentTeacher::class)->runAs($this->site, $fn);
    }

    private function url(string $path): string
    {
        return $this->tenantUrl('apex', 'manage/'.$path);
    }

    private function schedule(array $overrides = [], ?User $as = null): void
    {
        $this->actingAs($as ?? $this->nimal)->post($this->url("classes/{$this->chemistry->id}/live/schedule"), array_merge([
            'starts_on' => '2027-01-20', 'ends_on' => '2027-11-30', 'weekdays' => [5],
            'start_time' => '08:00', 'end_time' => '12:00', 'zoom_join_url' => self::ZOOM,
        ], $overrides))->assertSessionHasNoErrors();
    }

    private function sessions()
    {
        return $this->in(fn () => LiveSession::query()->orderBy('starts_at')->get());
    }

    private function payFor(User $student, string $month): void
    {
        $this->in(fn () => $this->payMonth(Enrolment::query()->where('student_id', $student->student()->value('id'))->firstOrFail(), $month));
    }

    public function test_a_schedule_makes_every_friday_8_to_12_from_20_january_to_30_november(): void
    {
        $this->schedule();

        $fridays = collect(CarbonPeriod::create('2027-01-20', '2027-11-30'))->filter(fn ($d) => $d->isFriday())->count();
        $sessions = $this->sessions();

        $this->assertCount($fridays, $sessions);
        $first = $sessions->first();
        $this->assertSame('2027-01-22 08:00', $first->local()->format('Y-m-d H:i'));
        $this->assertSame('12:00', $first->local('ends_at')->format('H:i'));
        $this->assertSame('2027-01-22 02:30:00', $first->starts_at->utc()->format('Y-m-d H:i:s')); // stored in UTC
        $this->assertSame(self::ZOOM, $first->zoom_join_url);
        $this->assertTrue($sessions->every(fn ($s) => $s->local()->isFriday()));
    }

    public function test_two_days_a_week(): void
    {
        $this->schedule(['ends_on' => '2027-01-31', 'weekdays' => [5, 7]]);

        // Fri 22, Sun 24, Fri 29, Sun 31
        $this->assertSame(['2027-01-22', '2027-01-24', '2027-01-29', '2027-01-31'], $this->sessions()->map(fn ($s) => $s->local()->toDateString())->all());
    }

    public function test_bad_schedules_are_refused(): void
    {
        $this->actingAs($this->nimal)->post($this->url("classes/{$this->chemistry->id}/live/schedule"), [
            'starts_on' => '2027-02-01', 'ends_on' => '2027-01-01', 'weekdays' => [5], 'start_time' => '08:00', 'end_time' => '12:00',
        ])->assertSessionHasErrors('ends_on');

        $this->actingAs($this->nimal)->post($this->url("classes/{$this->chemistry->id}/live/schedule"), [
            'starts_on' => '2027-01-01', 'ends_on' => '2027-02-01', 'weekdays' => [5], 'start_time' => '12:00', 'end_time' => '08:00',
        ])->assertSessionHasErrors('end_time');

        $this->actingAs($this->nimal)->post($this->url("classes/{$this->chemistry->id}/live/schedule"), [
            'starts_on' => '2027-01-01', 'ends_on' => '2027-02-01', 'weekdays' => [5], 'start_time' => '08:00', 'end_time' => '12:00',
            'zoom_join_url' => 'https://evil.example.com/j/1',
        ])->assertSessionHasErrors('zoom_join_url');

        $this->assertCount(0, $this->sessions());
    }

    public function test_every_teacher_schedules_only_their_own_classes(): void
    {
        $other = $this->makeOffering($this->site, ['title' => 'Biology']);

        $this->actingAs($this->nimal)->post($this->url("classes/{$other->id}/live/schedule"), [
            'starts_on' => '2027-01-20', 'ends_on' => '2027-02-20', 'weekdays' => [5], 'start_time' => '08:00', 'end_time' => '12:00',
        ])->assertNotFound();

        // The admin can schedule any class.
        $this->schedule(['ends_on' => '2027-02-20'], $this->admin);
        $this->assertGreaterThan(0, $this->sessions()->count());
    }

    public function test_status_scheduled_ongoing_completed_and_cancelled(): void
    {
        $this->schedule(['ends_on' => '2027-01-31']);
        [$first, $second] = $this->sessions()->take(2)->values()->all();
        $this->payFor($this->paid, '2027-01');

        $this->assertSame(LiveSession::SCHEDULED, $first->status());

        // 22 Jan 7.50: Join opens 15 minutes early.
        $this->travelTo(CarbonImmutable::parse('2027-01-22 07:50', 'Asia/Colombo'));
        $this->actingAs($this->paid)->get($this->tenantUrl('apex', "live/{$first->id}/join"))->assertRedirect(self::ZOOM);
        $this->assertSame(LiveSession::SCHEDULED, $first->fresh()->status()); // joined, but not started yet

        $this->travelTo(CarbonImmutable::parse('2027-01-22 08:05', 'Asia/Colombo'));
        $this->assertSame(LiveSession::ONGOING, $first->fresh()->status());

        // After 12.00: someone joined, so completed. The next Friday nobody joins: cancelled.
        $this->travelTo(CarbonImmutable::parse('2027-01-29 12:30', 'Asia/Colombo'));
        $this->assertSame(LiveSession::COMPLETED, $first->fresh()->status());
        $this->assertSame(LiveSession::CANCELLED, $second->fresh()->status());
    }

    public function test_staff_cancel_a_day_and_students_cannot_join_it(): void
    {
        $this->schedule(['ends_on' => '2027-01-31']);
        $first = $this->sessions()->first();
        $this->payFor($this->paid, '2027-01');

        $this->actingAs($this->nimal)->put($this->url("live/{$first->id}/cancel"), ['reason' => 'Teacher is ill'])->assertRedirect();
        $this->assertSame(LiveSession::CANCELLED, $first->fresh()->status());

        $this->travelTo(CarbonImmutable::parse('2027-01-22 08:00', 'Asia/Colombo'));
        $this->actingAs($this->paid)->get($this->tenantUrl('apex', "live/{$first->id}/join"))->assertRedirect();
        $this->assertSame(0, $this->in(fn () => LiveAttendance::query()->count()));
        $this->actingAs($this->paid)->get($this->tenantUrl('apex', 'live'))->assertOk()->assertSee('Teacher is ill');
    }

    public function test_changing_a_schedule_changes_only_days_still_to_come(): void
    {
        $this->schedule(['ends_on' => '2027-02-28']);
        $this->payFor($this->paid, '2027-01');

        // A past day with attendance, and a future day changed on its own.
        $this->travelTo(CarbonImmutable::parse('2027-01-22 08:30', 'Asia/Colombo'));
        $first = $this->sessions()->first();
        $this->actingAs($this->paid)->get($this->tenantUrl('apex', "live/{$first->id}/join"));
        $alone = $this->sessions()->firstWhere(fn ($s) => $s->local()->toDateString() === '2027-02-12');
        $this->actingAs($this->nimal)->put($this->url("live/{$alone->id}"), [
            'date' => '2027-02-12', 'start_time' => '14:00', 'end_time' => '16:00', 'zoom_join_url' => self::ZOOM,
        ])->assertSessionHasNoErrors();

        // On 1 Feb: move the schedule to 9.00 - 11.00.
        $this->travelTo(CarbonImmutable::parse('2027-02-01 10:00', 'Asia/Colombo'));
        $series = $this->in(fn () => LiveSeries::query()->firstOrFail());
        $this->actingAs($this->nimal)->put($this->url("live-schedules/{$series->id}"), [
            'starts_on' => '2027-01-20', 'ends_on' => '2027-02-28', 'weekdays' => [5],
            'start_time' => '09:00', 'end_time' => '11:00', 'zoom_join_url' => self::ZOOM,
        ])->assertSessionHasNoErrors();

        $byDate = $this->sessions()->keyBy(fn ($s) => $s->local()->toDateString());
        $this->assertSame('08:00', $byDate['2027-01-22']->local()->format('H:i'));  // over: unchanged
        $this->assertSame(1, $byDate['2027-01-22']->attendances()->count());       // attendance kept
        $this->assertSame('08:00', $byDate['2027-01-29']->local()->format('H:i'));  // over: unchanged
        $this->assertSame('09:00', $byDate['2027-02-05']->local()->format('H:i'));  // future: changed
        $this->assertSame('09:00', $byDate['2027-02-26']->local()->format('H:i'));
        $this->assertSame('14:00', $byDate['2027-02-12']->local()->format('H:i'));  // changed alone: kept
        $this->assertCount(6, $byDate); // Jan 22, 29; Feb 5, 12, 19, 26

        // With the switch on, the day changed alone follows the schedule too.
        $this->actingAs($this->nimal)->put($this->url("live-schedules/{$series->id}"), [
            'starts_on' => '2027-01-20', 'ends_on' => '2027-02-28', 'weekdays' => [5],
            'start_time' => '09:00', 'end_time' => '11:00', 'include_edited' => '1',
        ]);
        $this->assertSame('09:00', $this->sessions()->first(fn ($s) => $s->local()->toDateString() === '2027-02-12')->local()->format('H:i'));
    }

    public function test_removing_days_still_to_come_keeps_the_past(): void
    {
        $this->schedule(['ends_on' => '2027-02-28']);
        $this->travelTo(CarbonImmutable::parse('2027-02-01 10:00', 'Asia/Colombo'));
        $series = $this->in(fn () => LiveSeries::query()->firstOrFail());

        $this->actingAs($this->nimal)->delete($this->url("live-schedules/{$series->id}"))->assertRedirect();

        $this->assertSame(['2027-01-22', '2027-01-29'], $this->sessions()->map(fn ($s) => $s->local()->toDateString())->all());
    }

    public function test_join_needs_the_month_open_and_notes_attendance(): void
    {
        $this->schedule(['ends_on' => '2027-01-31']);
        $first = $this->sessions()->first();
        $this->payFor($this->paid, '2027-01');

        // Too early.
        $this->actingAs($this->paid)->get($this->tenantUrl('apex', "live/{$first->id}/join"))->assertRedirect();
        $this->assertSame(0, $this->in(fn () => LiveAttendance::query()->count()));

        $this->travelTo(CarbonImmutable::parse('2027-01-22 08:10', 'Asia/Colombo'));

        // Not paid: to the class page, no Zoom.
        $this->actingAs($this->unpaid)->get($this->tenantUrl('apex', "live/{$first->id}/join"))
            ->assertRedirect($this->tenantUrl('apex', 'classes/'.$this->chemistry->slug));

        // Paid: to Zoom, twice -> one row, 2 joins.
        $this->actingAs($this->paid)->get($this->tenantUrl('apex', "live/{$first->id}/join"))->assertRedirect(self::ZOOM);
        $this->actingAs($this->paid)->get($this->tenantUrl('apex', "live/{$first->id}/join"))->assertRedirect(self::ZOOM);

        $rows = $this->in(fn () => LiveAttendance::query()->get());
        $this->assertCount(1, $rows);
        $this->assertSame(2, $rows[0]->joins);

        $this->actingAs($this->nimal)->get($this->url("live/{$first->id}"))->assertOk()->assertSee('Paid Student');
    }

    public function test_a_free_card_student_can_join(): void
    {
        $this->schedule(['ends_on' => '2027-01-31']);
        $first = $this->sessions()->first();
        $card = $this->in(fn () => $this->chemistry->fees()->create(['name' => 'Free card', 'amount' => 0]));
        $this->in(fn () => Enrolment::query()->where('student_id', $this->unpaid->student()->value('id'))->update(['offering_fee_id' => $card->id]));

        $this->travelTo(CarbonImmutable::parse('2027-01-22 08:10', 'Asia/Colombo'));
        $this->actingAs($this->unpaid)->get($this->tenantUrl('apex', "live/{$first->id}/join"))->assertRedirect(self::ZOOM);
    }

    public function test_the_zoom_link_is_never_in_a_student_page(): void
    {
        $this->schedule(['ends_on' => '2027-01-31']);
        $this->payFor($this->paid, '2027-01');
        $this->travelTo(CarbonImmutable::parse('2027-01-22 08:00', 'Asia/Colombo'));

        $this->actingAs($this->paid)->get($this->tenantUrl('apex', 'live'))->assertOk()->assertSee('Join Zoom')->assertDontSee('zoom.us');
        $this->actingAs($this->paid)->get($this->tenantUrl('apex', 'dashboard'))->assertOk()->assertSee('Join Zoom')->assertDontSee('zoom.us');
        $this->actingAs($this->unpaid)->get($this->tenantUrl('apex', 'live'))->assertOk()->assertSee('Pay to join')->assertDontSee('Join Zoom');
    }

    public function test_a_recording_is_for_the_ticked_students_only_and_can_be_changed(): void
    {
        $this->schedule(['ends_on' => '2027-01-31']);
        $first = $this->sessions()->first();
        $this->payFor($this->paid, '2027-01');
        $this->travelTo(CarbonImmutable::parse('2027-01-22 08:10', 'Asia/Colombo'));
        $this->actingAs($this->paid)->get($this->tenantUrl('apex', "live/{$first->id}/join"));
        $this->travelTo(CarbonImmutable::parse('2027-01-22 13:00', 'Asia/Colombo'));

        $paidId = $this->in(fn () => $this->paid->student()->value('id'));
        $unpaidId = $this->in(fn () => $this->unpaid->student()->value('id'));

        // The form ticks the paid student by default.
        $this->actingAs($this->nimal)->get($this->url("live/{$first->id}"))->assertOk()->assertSee('Add the recording');
        $audience = $this->in(fn () => app(LiveRecording::class)->audience($first->fresh()));
        $this->assertSame([(int) $paidId], $audience['ticked']);

        $this->actingAs($this->nimal)->put($this->url("live/{$first->id}/recording"), [
            'video' => 'https://youtu.be/dQw4w9WgXcQ', 'students' => [$paidId],
        ])->assertSessionHasNoErrors();

        $lesson = $this->in(fn () => Lesson::query()->firstOrFail());
        $this->assertSame('2027-01', $lesson->month);
        $this->assertSame($lesson->id, $first->fresh()->lesson_id);
        $this->assertTrue($this->canWatch($this->paid, $lesson));
        $this->assertFalse($this->canWatch($this->unpaid, $lesson));

        // Later: add the other student too, and change the link.
        $this->actingAs($this->nimal)->put($this->url("live/{$first->id}/recording"), [
            'video' => 'https://www.youtube.com/watch?v=aaaaaaaaaaa', 'students' => [$paidId, $unpaidId],
        ])->assertSessionHasNoErrors();
        $this->assertSame(1, $this->in(fn () => Lesson::query()->count()));
        $this->assertSame('aaaaaaaaaaa', $this->in(fn () => Lesson::query()->value('video_ref')));
        $this->assertTrue($this->canWatch($this->unpaid, $lesson));
    }

    public function test_a_recording_cannot_be_given_to_a_student_of_another_class(): void
    {
        $this->schedule(['ends_on' => '2027-01-31']);
        $first = $this->sessions()->first();
        $outsider = $this->makeStudent($this->site, '+94712220099', 'Outsider');
        $this->travelTo(CarbonImmutable::parse('2027-01-22 13:00', 'Asia/Colombo'));

        $this->actingAs($this->nimal)->put($this->url("live/{$first->id}/recording"), [
            'video' => 'https://youtu.be/dQw4w9WgXcQ', 'students' => [$this->in(fn () => $outsider->student()->value('id'))],
        ])->assertSessionHasNoErrors();

        $this->assertSame(0, $this->in(fn () => Lesson::query()->firstOrFail()->chosenStudents()->count()));
    }

    public function test_a_bad_youtube_link_is_refused(): void
    {
        $this->schedule(['ends_on' => '2027-01-31']);
        $first = $this->sessions()->first();

        $this->actingAs($this->nimal)->put($this->url("live/{$first->id}/recording"), ['video' => 'not a link'])
            ->assertSessionHasErrors('video');
    }

    public function test_chosen_students_is_not_offered_in_ordinary_lesson_forms(): void
    {
        $this->actingAs($this->nimal)->post($this->url("classes/{$this->chemistry->id}/lessons"), [
            'links' => 'https://youtu.be/dQw4w9WgXcQ', 'month' => '2027-01', 'visibility' => 'selected', 'is_published' => '1',
        ])->assertSessionHasErrors('visibility');
    }

    public function test_panel_pages_render(): void
    {
        $this->schedule(['ends_on' => '2027-02-28']);
        $first = $this->sessions()->first();
        $series = $this->in(fn () => LiveSeries::query()->firstOrFail());

        $this->actingAs($this->nimal)->get($this->url('live'))->assertOk()->assertSee('Coming up');
        $this->actingAs($this->nimal)->get($this->url("classes/{$this->chemistry->id}/live"))->assertRedirect($this->url("classes/{$this->chemistry->id}"));
        $this->actingAs($this->nimal)->get($this->url("classes/{$this->chemistry->id}"))->assertOk()->assertSee('Fri')->assertSee('Extra videos');
        $this->actingAs($this->nimal)->get($this->url("classes/{$this->chemistry->id}?tab=videos"))->assertOk()->assertSee('No lessons yet');
        $this->actingAs($this->nimal)->get($this->url("classes/{$this->chemistry->id}/live/schedule"))->assertOk();
        $this->actingAs($this->nimal)->get($this->url("classes/{$this->chemistry->id}/live/day"))->assertOk();
        $this->actingAs($this->nimal)->get($this->url("live-schedules/{$series->id}/edit"))->assertOk()->assertSee('Changes apply to days from now on');
        $this->actingAs($this->nimal)->get($this->url("live/{$first->id}"))->assertOk();
        $this->actingAs($this->nimal)->get($this->url("live/{$first->id}/edit"))->assertOk();
    }

    private function canWatch(User $student, Lesson $lesson): bool
    {
        return $this->in(fn () => app(AccessService::class)->canWatch($student->student()->first(), $lesson->fresh())->allowed);
    }

    public function test_a_live_class_is_made_with_its_schedule_up_to_five_years(): void
    {
        $form = [
            'type' => 'class', 'delivery' => 'live', 'title' => 'Physics 2029', 'subject' => 'Physics', 'fee' => '2000',
            'old_lessons_access' => 'forever', 'past_lessons_access' => '0', 'grace_days' => '0', 'is_published' => '1',
            'add_schedule' => '1',
            'schedule' => ['starts_on' => '2026-12-26', 'ends_on' => '2029-07-31', 'weekdays' => [5], 'start_time' => '08:00', 'end_time' => '12:00'],
        ];

        $this->actingAs($this->nimal)->post($this->url('classes'), $form)->assertSessionHasNoErrors();

        $physics = $this->in(fn () => Offering::query()->where('title', 'Physics 2029')->firstOrFail());
        $this->assertTrue($physics->isLive());
        $days = $this->in(fn () => $physics->liveSessions()->count());
        $this->assertSame(135, $days); // every Friday from 2026-12-26 to 2029-07-31

        // More than five years: refused, and no class is made.
        $form['title'] = 'Too long';
        $form['schedule']['ends_on'] = '2032-01-01';
        $this->actingAs($this->nimal)->post($this->url('classes'), $form)->assertSessionHasErrors('schedule.ends_on');
        $this->assertFalse($this->in(fn () => Offering::query()->where('title', 'Too long')->exists()));
    }

    public function test_a_videos_only_class_has_no_schedule_tab(): void
    {
        $this->actingAs($this->nimal)->post($this->url('classes'), [
            'type' => 'class', 'delivery' => 'recorded', 'title' => 'Revision 2027', 'subject' => 'Chemistry', 'fee' => '1500',
            'old_lessons_access' => 'forever', 'past_lessons_access' => '0', 'grace_days' => '0', 'is_published' => '1',
            'add_schedule' => '1', 'schedule' => ['starts_on' => '2027-01-20', 'ends_on' => '2027-02-20', 'weekdays' => [5], 'start_time' => '08:00', 'end_time' => '12:00'],
        ])->assertSessionHasNoErrors();

        $revision = $this->in(fn () => Offering::query()->where('title', 'Revision 2027')->firstOrFail());
        $this->assertFalse($revision->isLive());
        $this->assertSame(0, $this->in(fn () => $revision->liveSessions()->count()));
        $this->actingAs($this->nimal)->get($this->url("classes/{$revision->id}"))->assertOk()->assertDontSee('Extra videos');
    }

    public function test_a_video_needs_the_day_to_be_over_or_cancelled(): void
    {
        $this->schedule(['ends_on' => '2027-01-31']);
        [$first, $second] = $this->sessions()->all();
        $video = ['video' => 'https://youtu.be/dQw4w9WgXcQ'];

        // Still to come: not yet.
        $this->actingAs($this->nimal)->put($this->url("live/{$first->id}/recording"), $video)->assertSessionHasErrors('video');

        // Cancelled: a video can still be added, and the status says so.
        $this->actingAs($this->nimal)->put($this->url("live/{$second->id}/cancel"))->assertSessionHasNoErrors();
        $this->actingAs($this->nimal)->put($this->url("live/{$second->id}/recording"), $video)->assertSessionHasNoErrors();
        $this->assertSame(LiveSession::RECORDED, $this->in(fn () => $second->fresh()->status()));

        // Over with nobody joined: cancelled, until a video is added.
        $this->travelTo(CarbonImmutable::parse('2027-01-22 13:00', 'Asia/Colombo'));
        $this->assertSame(LiveSession::CANCELLED, $this->in(fn () => $first->fresh()->status()));
        $this->actingAs($this->nimal)->put($this->url("live/{$first->id}/recording"), $video)->assertSessionHasNoErrors();
        $this->assertSame(LiveSession::RECORDED, $this->in(fn () => $first->fresh()->status()));
    }

    public function test_start_without_zoom_keys_opens_the_pasted_link_and_live_shows_today(): void
    {
        $this->schedule(['ends_on' => '2027-01-31']);
        $first = $this->sessions()->first();
        $this->travelTo(CarbonImmutable::parse('2027-01-22 07:30', 'Asia/Colombo'));

        $this->actingAs($this->nimal)->get($this->url('live'))->assertOk()
            ->assertSee('Today')->assertSee('Chemistry 2027')->assertSee($this->url("live/{$first->id}/start"), false);

        $this->actingAs($this->nimal)->get($this->url("live/{$first->id}/start"))->assertRedirect(self::ZOOM);

        // Somebody else's class: no.
        $other = User::create([
            'teacher_id' => $this->site->id, 'role' => Role::Instructor, 'name' => 'Dilini', 'phone' => '+94771110002',
            'email' => 'dilini@example.com', 'password' => 'password', 'status' => 'active', 'permissions' => ['lessons' => true],
        ]);
        $this->actingAs($other)->get($this->url("live/{$first->id}/start"))->assertNotFound();
    }

    public function test_a_live_class_takes_its_dates_from_its_class_days(): void
    {
        $this->schedule(['starts_on' => '2027-01-20', 'ends_on' => '2027-11-30']);
        $class = fn () => $this->in(fn () => $this->chemistry->fresh());

        $this->assertSame('2027-01-22', $class()->starts_on->toDateString()); // first Friday
        $this->assertSame('2027-11-26', $class()->ends_on->toDateString());   // last Friday

        // A day added after the schedule moves the end.
        $this->actingAs($this->nimal)->post($this->url("classes/{$this->chemistry->id}/live/day"), [
            'date' => '2027-12-10', 'start_time' => '08:00', 'end_time' => '12:00', 'zoom_join_url' => self::ZOOM,
        ])->assertSessionHasNoErrors();
        $this->assertSame('2027-12-10', $class()->ends_on->toDateString());

        // Typed dates are ignored for a live class.
        $this->actingAs($this->nimal)->put($this->url("classes/{$this->chemistry->id}"), [
            'title' => 'Chemistry 2027', 'subject' => 'Chemistry', 'fee' => '2500', 'delivery' => 'live',
            'starts_on' => '2030-01-01', 'ends_on' => '2030-02-01',
            'old_lessons_access' => 'forever', 'past_lessons_access' => '0', 'grace_days' => '0', 'is_published' => '1',
        ])->assertSessionHasNoErrors();
        $this->assertSame('2027-01-22', $class()->starts_on->toDateString());
        $this->assertSame('2027-12-10', $class()->ends_on->toDateString());
    }
}
