<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Enums\SiteKind;
use App\Models\LiveSeries;
use App\Models\LiveSession;
use App\Models\Offering;
use App\Models\Teacher;
use App\Models\User;
use App\Services\Zoom\ZoomCredentials;
use App\Tenancy\CurrentTeacher;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\Concerns\BuildsTenant;
use Tests\TestCase;

/**
 * Zoom API: keys in Settings, meetings made 14 days ahead, kept in step
 * with day changes, errors and retry, and the signed webhook. Zoom itself
 * is faked: no real call leaves the test.
 */
class ZoomApiTest extends TestCase
{
    use BuildsTenant, RefreshDatabase;

    private Teacher $site;

    private User $admin;

    private User $nimal;

    private Offering $chemistry;

    private int $meetingNo = 0;

    protected function setUp(): void
    {
        parent::setUp();

        Http::preventStrayRequests();
        $this->travelTo(CarbonImmutable::parse('2027-01-10 09:00', 'Asia/Colombo'));

        $this->site = $this->makeTeacher('apex', ownerPhone: '+94770000100');
        $this->site->forceFill([
            'kind' => SiteKind::Institute,
            'zoom_account_id' => 'acc-1', 'zoom_client_id' => 'cid-1', 'zoom_client_secret' => 'sec-1', 'zoom_webhook_secret' => 'hook-secret',
        ])->save();
        $this->admin = $this->ownerOf($this->site);
        $this->nimal = User::create([
            'teacher_id' => $this->site->id, 'role' => Role::Instructor, 'name' => 'Nimal', 'phone' => '+94771110001',
            'email' => 'nimal@example.com', 'zoom_email' => 'nimal.zoom@example.com', 'password' => 'password', 'status' => 'active',
            'permissions' => ['lessons' => true],
        ]);
        $this->chemistry = $this->makeOffering($this->site, ['title' => 'Chemistry 2027', 'instructor_id' => $this->nimal->id]);
    }

    private int $createStatus = 201;

    private int $tokenStatus = 200;

    private function fakeZoom(int $createStatus = 201): void
    {
        $this->createStatus = $createStatus;

        Http::fake([
            // The token names the app it was given to: tok-1 (site), tok-<client id> (others).
            'zoom.us/oauth/token*' => fn (Request $request) => $this->tokenStatus === 200
                ? Http::response(['access_token' => $this->tokenFor($request), 'expires_in' => 3600])
                : Http::response(['reason' => 'Invalid client_id or client_secret'], $this->tokenStatus),
            'api.zoom.us/v2/users/me' => Http::response(['email' => 'owner@apex.lk', 'first_name' => 'Apex', 'last_name' => 'Owner']),
            'api.zoom.us/v2/users/*/meetings' => function () {
                if ($this->createStatus !== 201) {
                    return Http::response(['code' => 1001, 'message' => 'User does not exist'], $this->createStatus);
                }
                $n = ++$this->meetingNo;

                return Http::response(['id' => 9000 + $n, 'join_url' => "https://us06web.zoom.us/j/{$n}?pwd=x", 'password' => 'PASS'.$n], 201);
            },
            'api.zoom.us/v2/meetings/*' => fn (Request $request) => $request->method() === 'GET'
                ? Http::response(['id' => 1, 'start_url' => 'https://us06web.zoom.us/s/host-start?zak=abc'])
                : Http::response(null, 204),
        ]);
    }

    private function tokenFor(Request $request): string
    {
        $client = explode(':', (string) base64_decode(substr($request->header('Authorization')[0] ?? '', 6)))[0];

        return $client === 'cid-1' ? 'tok-1' : 'tok-'.$client;
    }

    private function useMode(string $mode): void
    {
        $this->actingAs($this->admin)->put($this->tenantUrl('apex', 'manage/settings/zoom'), ['zoom_mode' => $mode])->assertSessionHasNoErrors();
        $this->assertSame($mode, $this->site->fresh()->zoomMode());
    }

    private function giveNimalOwnKeys(): void
    {
        $this->actingAs($this->nimal)->put($this->url('my-zoom'), [
            'zoom_account_id' => 'acc-n', 'zoom_client_id' => 'nimal-app', 'zoom_client_secret' => 'sec-n', 'zoom_webhook_secret' => 'nimal-hook',
        ])->assertSessionHasNoErrors();
    }

    private function in(callable $fn): mixed
    {
        return app(CurrentTeacher::class)->runAs($this->site, $fn);
    }

    private function url(string $path): string
    {
        return $this->tenantUrl('apex', 'manage/'.$path);
    }

    private function sessions()
    {
        return $this->in(fn () => LiveSession::query()->orderBy('starts_at')->get());
    }

    private function schedule(array $overrides = []): void
    {
        $this->actingAs($this->nimal)->post($this->url("classes/{$this->chemistry->id}/live/schedule"), array_merge([
            'starts_on' => '2027-01-11', 'ends_on' => '2027-02-28', 'weekdays' => [5], 'start_time' => '08:00', 'end_time' => '12:00',
        ], $overrides))->assertSessionHasNoErrors();
    }

    public function test_meetings_are_made_only_for_the_next_14_days_with_the_right_settings(): void
    {
        $this->fakeZoom();
        $this->schedule();

        // 14 days from 10 Jan: Fridays 15 and 22 Jan.
        $byDate = $this->sessions()->keyBy(fn ($s) => $s->local()->toDateString());
        $this->assertTrue($byDate['2027-01-15']->zoom_managed);
        $this->assertSame('https://us06web.zoom.us/j/1?pwd=x', $byDate['2027-01-15']->zoom_join_url);
        $this->assertSame('9001', $byDate['2027-01-15']->zoom_meeting_id);
        $this->assertTrue($byDate['2027-01-22']->zoom_managed);
        $this->assertNull($byDate['2027-01-29']->zoom_join_url);
        $this->assertNull($byDate['2027-02-26']->zoom_join_url);

        Http::assertSent(function (Request $request) {
            if (! str_contains($request->url(), '/meetings') || $request->method() !== 'POST') {
                return false;
            }

            return str_contains($request->url(), '/users/nimal.zoom%40example.com/meetings')
                && $request['start_time'] === '2027-01-15T02:30:00Z'
                && $request['duration'] === 240
                && $request['timezone'] === 'Asia/Colombo'
                && $request['settings']['waiting_room'] === false
                && $request['settings']['join_before_host'] === false
                && $request['settings']['mute_upon_entry'] === true;
        });

        // One token for both meetings.
        Http::assertSentCount(3);
    }

    public function test_the_hourly_job_makes_meetings_as_days_come_within_14_days(): void
    {
        $this->fakeZoom();
        $this->schedule();

        $this->travelTo(CarbonImmutable::parse('2027-01-20 09:00', 'Asia/Colombo'));
        $this->artisan('zoom:prepare')->assertSuccessful();

        $byDate = $this->sessions()->keyBy(fn ($s) => $s->local()->toDateString());
        $this->assertTrue($byDate['2027-01-29']->zoom_managed);   // now within 14 days
        $this->assertNull($byDate['2027-02-05']->zoom_join_url);
    }

    public function test_a_link_pasted_by_hand_is_never_replaced(): void
    {
        $this->fakeZoom();
        $this->schedule(['zoom_join_url' => 'https://zoom.us/j/111']);

        $this->assertTrue($this->sessions()->every(fn ($s) => $s->zoom_join_url === 'https://zoom.us/j/111' && ! $s->zoom_managed));
        Http::assertNothingSent();
    }

    public function test_changing_a_day_updates_the_zoom_meeting(): void
    {
        $this->fakeZoom();
        $this->schedule();
        $day = $this->sessions()->first();

        $this->actingAs($this->nimal)->put($this->url("live/{$day->id}"), [
            'date' => '2027-01-15', 'start_time' => '09:00', 'end_time' => '11:00', 'zoom_join_url' => $day->zoom_join_url,
        ])->assertSessionHasNoErrors();

        Http::assertSent(fn (Request $r) => $r->method() === 'PATCH'
            && str_ends_with($r->url(), '/meetings/9001')
            && $r['start_time'] === '2027-01-15T03:30:00Z'
            && $r['duration'] === 120);
        $this->assertTrue($day->fresh()->zoom_managed);
        $this->assertSame('9001', $day->fresh()->zoom_meeting_id);
        $this->assertSame('ok', $day->fresh()->zoom_sync);
    }

    public function test_typing_another_link_replaces_the_made_meeting(): void
    {
        $this->fakeZoom();
        $this->schedule();
        $day = $this->sessions()->first();

        $this->actingAs($this->nimal)->put($this->url("live/{$day->id}"), [
            'date' => '2027-01-15', 'start_time' => '08:00', 'end_time' => '12:00', 'zoom_join_url' => 'https://zoom.us/j/555',
        ])->assertSessionHasNoErrors();

        Http::assertSent(fn (Request $r) => $r->method() === 'DELETE' && str_ends_with($r->url(), '/meetings/9001'));
        $this->assertSame('https://zoom.us/j/555', $day->fresh()->zoom_join_url);
        $this->assertFalse($day->fresh()->zoom_managed);
    }

    public function test_cancelling_deletes_the_meeting_and_putting_back_makes_a_new_one(): void
    {
        $this->fakeZoom();
        $this->schedule();
        $day = $this->sessions()->first();

        $this->actingAs($this->nimal)->put($this->url("live/{$day->id}/cancel"), ['reason' => 'Holiday'])->assertRedirect();
        Http::assertSent(fn (Request $r) => $r->method() === 'DELETE' && str_ends_with($r->url(), '/meetings/9001'));
        $this->assertNull($day->fresh()->zoom_join_url);

        $this->actingAs($this->nimal)->put($this->url("live/{$day->id}/cancel"), ['restore' => '1'])->assertRedirect();
        $this->assertTrue($day->fresh()->zoom_managed);
        $this->assertNotSame('9001', $day->fresh()->zoom_meeting_id);
    }

    public function test_changing_the_schedule_deletes_the_old_future_meetings(): void
    {
        $this->fakeZoom();
        $this->schedule();
        $series = $this->in(fn () => LiveSeries::query()->firstOrFail());

        $this->actingAs($this->nimal)->put($this->url("live-schedules/{$series->id}"), [
            'starts_on' => '2027-01-11', 'ends_on' => '2027-02-28', 'weekdays' => [6], 'start_time' => '08:00', 'end_time' => '12:00',
        ])->assertSessionHasNoErrors();

        Http::assertSent(fn (Request $r) => $r->method() === 'DELETE' && str_ends_with($r->url(), '/meetings/9001'));
        Http::assertSent(fn (Request $r) => $r->method() === 'DELETE' && str_ends_with($r->url(), '/meetings/9002'));
        // New Saturdays within 14 days get meetings.
        $saturdays = $this->sessions()->filter(fn ($s) => $s->local()->isSaturday() && $s->zoom_managed);
        $this->assertCount(2, $saturdays); // 16 and 23 Jan
    }

    public function test_a_zoom_error_keeps_the_day_and_can_be_retried(): void
    {
        $this->fakeZoom(createStatus: 404);
        $this->schedule();

        $day = $this->sessions()->first();
        $this->assertSame('failed', $day->zoom_sync);
        $this->assertStringContainsString('Zoom email', $day->zoom_error);
        $this->assertNull($day->zoom_join_url);
        $this->actingAs($this->nimal)->get($this->url("live/{$day->id}"))->assertOk()->assertSee('Try again');

        $this->createStatus = 201;
        $this->actingAs($this->nimal)->post($this->url("live/{$day->id}/zoom"))->assertRedirect();
        $this->assertSame('ok', $day->fresh()->zoom_sync);
        $this->assertStringStartsWith('https://us06web.zoom.us/j/', $day->fresh()->zoom_join_url);
    }

    public function test_create_zoom_now_works_for_a_day_further_away(): void
    {
        $this->fakeZoom();
        $this->schedule();
        $far = $this->sessions()->last();
        $this->assertNull($far->zoom_join_url);

        $this->actingAs($this->nimal)->post($this->url("live/{$far->id}/zoom"))->assertRedirect();
        $this->assertTrue($far->fresh()->zoom_managed);
    }

    public function test_without_keys_nothing_is_sent_and_links_are_pasted(): void
    {
        $this->site->forceFill(['zoom_account_id' => null, 'zoom_client_id' => null, 'zoom_client_secret' => null])->save();
        $this->schedule();

        Http::assertNothingSent();
        $this->assertTrue($this->sessions()->every(fn ($s) => $s->zoom_join_url === null));
    }

    public function test_env_keys_are_used_only_on_a_local_computer(): void
    {
        $this->site->forceFill(['zoom_account_id' => null, 'zoom_client_id' => null, 'zoom_client_secret' => null])->save();
        config(['nexora.zoom.local_fallback' => ['account_id' => 'env-a', 'client_id' => 'env-c', 'client_secret' => 'env-s', 'webhook_secret' => null]]);

        $this->assertNull(ZoomCredentials::for($this->site->fresh())); // testing, not local

        $this->app['env'] = 'local';
        $keys = ZoomCredentials::for($this->site->fresh());
        $this->assertSame('env-a', $keys?->accountId);
        $this->assertTrue($keys->fromEnv);

        $this->app['env'] = 'production';
        $this->assertNull(ZoomCredentials::for($this->site->fresh()));
    }

    public function test_the_owner_saves_keys_encrypted_and_they_are_never_shown(): void
    {
        $this->site->forceFill(['zoom_account_id' => null, 'zoom_client_id' => null, 'zoom_client_secret' => null, 'zoom_webhook_secret' => null])->save();

        $this->actingAs($this->admin)->put($this->url('settings/zoom'), [
            'zoom_account_id' => 'ACC-REAL', 'zoom_client_id' => 'CID-REAL', 'zoom_client_secret' => 'SECRET-REAL', 'zoom_email' => 'Owner@Apex.lk',
        ])->assertRedirect();

        $raw = DB::table('teachers')->where('id', $this->site->id)->first();
        $this->assertNotSame('SECRET-REAL', $raw->zoom_client_secret);
        $this->assertSame('SECRET-REAL', $this->site->fresh()->zoom_client_secret);
        $this->assertSame('owner@apex.lk', $this->admin->fresh()->zoom_email);

        // Empty fields keep the saved keys.
        $this->actingAs($this->admin)->put($this->url('settings/zoom'), ['zoom_client_secret' => ''])->assertRedirect();
        $this->assertSame('SECRET-REAL', $this->site->fresh()->zoom_client_secret);

        $this->actingAs($this->admin)->get($this->url('settings/zoom'))
            ->assertOk()->assertSee('Keys saved')->assertDontSee('SECRET-REAL')->assertDontSee('ACC-REAL')->assertDontSee('CID-REAL');
        $this->assertStringNotContainsString('SECRET-REAL', json_encode($this->site->fresh()->toArray()));

        $this->actingAs($this->admin)->put($this->url('settings/zoom'), ['remove' => '1'])->assertRedirect();
        $this->assertNull($this->site->fresh()->zoom_client_secret);
    }

    public function test_test_connection(): void
    {
        $this->fakeZoom();
        $this->actingAs($this->admin)->post($this->url('settings/zoom/test'))->assertSessionHas('status');
        $this->assertNotNull($this->site->fresh()->zoom_checked_at);

        $this->tokenStatus = 400;
        cache()->flush();
        $this->actingAs($this->admin)->post($this->url('settings/zoom/test'))->assertSessionHasErrors('zoom');
    }

    public function test_only_the_owner_manages_zoom_keys(): void
    {
        $this->actingAs($this->nimal)->put($this->url('settings/zoom'), ['zoom_client_secret' => 'x'])->assertForbidden();
        $this->actingAs($this->nimal)->post($this->url('settings/zoom/test'))->assertForbidden();
    }

    private function webhook(array $body, ?string $secret = 'hook-secret', ?int $timestamp = null)
    {
        $json = json_encode($body);
        $timestamp ??= time();
        $signature = 'v0='.hash_hmac('sha256', "v0:{$timestamp}:{$json}", (string) $secret);

        return $this->call('POST', $this->tenantUrl('apex', 'zoom/webhook'), [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_ZM_REQUEST_TIMESTAMP' => (string) $timestamp,
            'HTTP_X_ZM_SIGNATURE' => $signature,
        ], $json);
    }

    public function test_webhook_url_validation(): void
    {
        $this->webhook(['event' => 'endpoint.url_validation', 'payload' => ['plainToken' => 'abc123']])
            ->assertOk()
            ->assertExactJson(['plainToken' => 'abc123', 'encryptedToken' => hash_hmac('sha256', 'abc123', 'hook-secret')]);
    }

    public function test_webhook_refuses_bad_or_old_signatures(): void
    {
        $this->webhook(['event' => 'meeting.ended'], secret: 'wrong')->assertUnauthorized();
        $this->webhook(['event' => 'meeting.ended'], timestamp: time() - 600)->assertUnauthorized();
    }

    public function test_meeting_ended_marks_the_day_completed_or_cancelled(): void
    {
        $this->fakeZoom();
        $this->schedule();
        [$first, $second] = $this->sessions()->take(2)->values()->all();
        $student = $this->makeStudent($this->site, '+94712220001', 'Amaya');
        $this->enrol($student, $this->chemistry);
        $this->in(fn () => $first->attendances()->create(['student_id' => $student->student()->value('id'), 'first_joined_at' => now(), 'last_joined_at' => now()]));

        $this->travelTo(CarbonImmutable::parse('2027-01-15 09:00', 'Asia/Colombo'));
        $this->webhook(['event' => 'meeting.ended', 'payload' => ['object' => ['id' => 9001]]])->assertOk();
        $this->webhook(['event' => 'meeting.ended', 'payload' => ['object' => ['id' => 9002]]])->assertOk();

        $this->assertSame(LiveSession::COMPLETED, $first->fresh()->status());   // ended early, someone joined
        $this->assertSame(LiveSession::CANCELLED, $second->fresh()->status());  // nobody joined
        $this->assertFalse($first->fresh()->isJoinable());
    }

    public function test_a_webhook_does_not_touch_another_sites_meetings(): void
    {
        $this->fakeZoom();
        $this->schedule();
        $other = $this->makeTeacher('other', ownerPhone: '+94770000999');
        $other->forceFill(['zoom_webhook_secret' => 'other-secret'])->save();

        $json = json_encode(['event' => 'meeting.ended', 'payload' => ['object' => ['id' => 9001]]]);
        $ts = time();
        $this->call('POST', $this->tenantUrl('other', 'zoom/webhook'), [], [], [], [
            'CONTENT_TYPE' => 'application/json', 'HTTP_X_ZM_REQUEST_TIMESTAMP' => (string) $ts,
            'HTTP_X_ZM_SIGNATURE' => 'v0='.hash_hmac('sha256', "v0:{$ts}:{$json}", 'other-secret'),
        ], $json)->assertOk();

        $this->assertNull($this->sessions()->first()->ended_at);
    }

    public function test_start_opens_zoom_as_the_host_with_a_fresh_start_link(): void
    {
        $this->fakeZoom();
        $this->schedule();
        $first = $this->sessions()->first();
        $this->travelTo($first->starts_at->subMinutes(30));

        $this->actingAs($this->nimal)->get($this->url("live/{$first->id}/start"))
            ->assertRedirect('https://us06web.zoom.us/s/host-start?zak=abc');

        Http::assertSent(fn ($request) => $request->method() === 'GET' && str_ends_with($request->url(), '/meetings/'.$first->zoom_meeting_id));
    }

    public function test_way_1_one_account_for_everyone_makes_every_meeting_on_the_account_owner(): void
    {
        $this->useMode('shared');
        $this->fakeZoom();
        $this->schedule();

        Http::assertSent(fn (Request $r) => $r->method() === 'POST' && str_contains($r->url(), '/users/me/meetings'));
        Http::assertNotSent(fn (Request $r) => str_contains($r->url(), 'nimal.zoom'));
        $this->assertNull($this->sessions()->first()->zoom_user_id);
    }

    public function test_way_2_a_zoom_user_for_each_teacher_uses_the_teachers_zoom_email(): void
    {
        $this->useMode('users');
        $this->fakeZoom();
        $this->schedule();

        Http::assertSent(fn (Request $r) => $r->method() === 'POST' && str_contains($r->url(), '/users/nimal.zoom%40example.com/meetings'));
    }

    public function test_way_3_a_teachers_own_account_makes_changes_and_deletes_meetings_there(): void
    {
        $this->useMode('own');
        $this->fakeZoom();
        $this->giveNimalOwnKeys();

        // Keys are encrypted and never shown.
        $raw = DB::table('users')->where('id', $this->nimal->id)->value('zoom_client_secret');
        $this->assertNotSame('sec-n', $raw);
        $this->actingAs($this->nimal)->get($this->url('my-zoom'))->assertOk()->assertDontSee('sec-n')->assertSee('Your own Zoom account');

        $this->schedule();
        $first = $this->sessions()->first();
        $this->assertSame($this->nimal->id, $first->zoom_user_id);
        Http::assertSent(fn (Request $r) => $r->method() === 'POST' && str_contains($r->url(), '/users/me/meetings') && $r->header('Authorization')[0] === 'Bearer tok-nimal-app');

        // Cancelling deletes it on Nimal's account, even after the mode changed.
        $this->useMode('users');
        $this->actingAs($this->nimal)->put($this->url("live/{$first->id}/cancel"))->assertSessionHasNoErrors();
        Http::assertSent(fn (Request $r) => $r->method() === 'DELETE' && $r->header('Authorization')[0] === 'Bearer tok-nimal-app');
    }

    public function test_way_3_a_teacher_without_own_keys_uses_the_institute_account(): void
    {
        $this->useMode('own');
        $this->fakeZoom();
        $this->schedule();

        $this->assertNull($this->sessions()->first()->zoom_user_id);
        Http::assertSent(fn (Request $r) => $r->method() === 'POST' && str_contains($r->url(), '/users/me/meetings') && $r->header('Authorization')[0] === 'Bearer tok-1');
    }

    public function test_my_zoom_is_only_for_teachers_in_way_3(): void
    {
        $this->actingAs($this->nimal)->get($this->url('my-zoom'))->assertNotFound(); // way 2 (default)
        $this->useMode('own');
        $this->actingAs($this->nimal)->get($this->url('my-zoom'))->assertOk();
        $this->actingAs($this->nimal)->get($this->url(''))->assertSee('My Zoom');
        $this->actingAs($this->admin)->get($this->url('my-zoom'))->assertForbidden();

        // A teacher-only site has no ways to choose.
        $solo = $this->makeTeacher('kasun', ownerPhone: '+94770000200');
        $solo->forceFill(['zoom_mode' => 'own'])->save();
        $this->assertSame('users', $solo->fresh()->zoomMode());
        $this->actingAs($this->admin)->get($this->tenantUrl('apex', 'manage/settings/zoom'))->assertOk()
            ->assertSee('How do your teachers use Zoom?')->assertSee('Your teachers and Zoom');
    }

    public function test_a_webhook_signed_by_a_teachers_own_app_ends_only_their_meeting(): void
    {
        $this->useMode('own');
        $this->fakeZoom();
        $this->giveNimalOwnKeys();
        $this->schedule();
        $first = $this->sessions()->first();
        $body = ['event' => 'meeting.ended', 'payload' => ['object' => ['id' => $first->zoom_meeting_id]]];

        // The institute's secret cannot end a meeting on Nimal's account.
        $this->webhook($body)->assertOk();
        $this->assertNull($this->sessions()->first()->ended_at);

        $this->webhook($body, 'nimal-hook')->assertOk();
        $this->assertNotNull($this->sessions()->first()->ended_at);
        $this->webhook($body, 'someone-else')->assertUnauthorized();
    }
}
