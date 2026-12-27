<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Enums\SiteKind;
use App\Enums\TeacherStatus;
use App\Models\Announcement;
use App\Models\Enrolment;
use App\Models\FeeReminder;
use App\Models\Offering;
use App\Models\PaymentPeriod;
use App\Models\Teacher;
use App\Models\User;
use App\Services\Sms\SmsSender;
use App\Tenancy\CurrentTeacher;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\BuildsTenant;
use Tests\Fakes\FakeSms;
use Tests\TestCase;

/**
 * Class fee reminders: from a class's list (in the app and SMS), skipping
 * the paid / waiting / reminded today, and by themselves on the day.
 */
class FeeRemindersTest extends TestCase
{
    use BuildsTenant, RefreshDatabase;

    private Teacher $site;

    private User $owner;

    private User $ruwan;

    private User $amaya;

    private User $nethmi;

    private User $kavindu;

    private Offering $chemistry;

    private FakeSms $sms;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->sms = new FakeSms;
        $this->app->instance(SmsSender::class, $this->sms);
        $this->travelTo(CarbonImmutable::parse('2027-01-05 10:00', 'Asia/Colombo'));

        $this->site = $this->makeTeacher('apex');
        $this->site->forceFill(['kind' => SiteKind::Institute])->save();
        $this->owner = $this->ownerOf($this->site);
        $this->ruwan = User::create([
            'teacher_id' => $this->site->id, 'role' => Role::Instructor, 'name' => 'Ruwan', 'phone' => '+94771110001',
            'password' => 'password', 'status' => 'active', 'permissions' => ['lessons' => true, 'students' => true, 'payments' => true],
        ]);
        $this->chemistry = $this->makeOffering($this->site, ['title' => 'Chemistry', 'fee' => 2500, 'instructor_id' => $this->ruwan->id]);
        $this->amaya = $this->makeStudent($this->site, '+94712223333', 'Amaya');
        $this->nethmi = $this->makeStudent($this->site, '+94714445555', 'Nethmi');
        $this->kavindu = $this->makeStudent($this->site, '+94716667777', 'Kavindu');
        $amayaIn = $this->enrol($this->amaya, $this->chemistry);
        $this->enrol($this->nethmi, $this->chemistry);
        $this->enrol($this->kavindu, $this->chemistry);
        $this->in(fn () => PaymentPeriod::create(['enrolment_id' => $amayaIn->id, 'month' => '2027-02', 'source' => PaymentPeriod::SOURCE_MANUAL]));
        $this->travelTo(CarbonImmutable::parse('2027-02-10 10:00', 'Asia/Colombo'));
    }

    private function in(callable $fn): mixed
    {
        return app(CurrentTeacher::class)->runAs($this->site, $fn);
    }

    private function url(string $path): string
    {
        return $this->tenantUrl('apex', $path);
    }

    private function sid(User $u): int
    {
        return $this->in(fn () => $u->student()->first()->id);
    }

    private function remind(array $students, array $extra = [])
    {
        return $this->actingAs($this->owner)->post($this->url("manage/classes/{$this->chemistry->id}/students/remind"), $extra + [
            'month' => '2027-02', 'students' => $students, 'text' => '{name}, {class} {month} fee ({amount}) is due. {link}', 'in_app' => '1', 'sms' => '1',
        ]);
    }

    public function test_the_office_reminds_unpaid_students_in_the_app_and_by_sms(): void
    {
        $page = $this->actingAs($this->owner)->get($this->url("manage/classes/{$this->chemistry->id}/students?month=2027-02"))->assertOk();
        $page->assertSee('Send reminder')->assertSee('form="remind-form"', false);

        // Amaya paid: she is skipped even if ticked.
        $this->remind([$this->sid($this->nethmi), $this->sid($this->kavindu), $this->sid($this->amaya)])
            ->assertRedirect()->assertSessionHas('status', fn ($s) => str_contains($s, 'Reminded 2 students') && str_contains($s, '1 skipped'));

        $this->assertCount(2, $this->sms->sent);
        $this->assertSame('+94714445555', $this->sms->sent[0]['to'] === '+94714445555' ? '+94714445555' : $this->sms->sent[1]['to']);
        $text = collect($this->sms->sent)->firstWhere('to', '+94714445555')['message'];
        $this->assertStringContainsString('Nethmi, Chemistry February 2027 fee (LKR 2,500) is due.', $text);
        $this->assertStringContainsString('/pay?class='.$this->chemistry->slug, $text);

        // Nethmi sees it under the bell; Amaya does not.
        $this->actingAs($this->nethmi)->get($this->url('announcements'))->assertSee('Fee reminder: Chemistry · February 2027')->assertSee('Pay now');
        $this->actingAs($this->amaya)->get($this->url('announcements'))->assertDontSee('Fee reminder');
        // It is not in the staff announcements list.
        $this->actingAs($this->owner)->get($this->url('manage/announcements'))->assertDontSee('Fee reminder');

        // Once a day: sending again today skips them.
        $this->remind([$this->sid($this->nethmi)])->assertSessionHas('status', fn ($s) => str_contains($s, 'Reminded 0') && str_contains($s, '1 skipped'));
        $this->actingAs($this->owner)->get($this->url("manage/classes/{$this->chemistry->id}/students?month=2027-02"))->assertSee('Reminded 10 Feb');
    }

    public function test_a_waiting_slip_is_not_reminded_and_app_only_sends_no_sms(): void
    {
        $in = $this->in(fn () => Enrolment::query()->where('student_id', $this->sid($this->kavindu))->value('id'));
        $this->actingAs($this->kavindu)->post($this->url('pay'), ['lines' => [$in => ['2027-02']], 'slip' => UploadedFile::fake()->image('s.jpg', 600, 900)]);

        $this->remind([$this->sid($this->nethmi), $this->sid($this->kavindu)], ['sms' => '0'])
            ->assertSessionHas('status', fn ($s) => str_contains($s, 'Reminded 1') && str_contains($s, '1 skipped'));
        $this->assertCount(0, $this->sms->sent);
        $this->assertSame(1, $this->in(fn () => Announcement::query()->where('kind', 'reminder')->count()));

        $this->remind([$this->sid($this->nethmi)], ['sms' => '0', 'in_app' => '0'])->assertSessionHasErrors('remind');
    }

    public function test_teachers_cannot_send_reminders(): void
    {
        $this->actingAs($this->ruwan)->get($this->url("manage/classes/{$this->chemistry->id}/students?month=2027-02"))->assertDontSee('Send reminder');
        $this->actingAs($this->ruwan)->post($this->url("manage/classes/{$this->chemistry->id}/students/remind"), [
            'month' => '2027-02', 'students' => [$this->sid($this->nethmi)], 'text' => 'x', 'in_app' => '1',
        ])->assertForbidden();
    }

    public function test_reminders_go_by_themselves_on_the_sites_day(): void
    {
        $this->actingAs($this->owner)->put($this->url('manage/settings/payments'), [
            'auto_remind' => '1', 'auto_remind_day' => '12', 'auto_remind_sms' => '1', 'remind_text' => 'Dear {name}, {class} {month}: {amount}.',
        ])->assertSessionHasNoErrors();

        // Not the day yet.
        $this->artisan('payments:remind-due')->assertSuccessful();
        $this->assertSame(0, $this->in(fn () => FeeReminder::query()->count()));

        $this->travelTo(CarbonImmutable::parse('2027-02-12 09:00', 'Asia/Colombo'));
        $this->artisan('payments:remind-due')->expectsOutputToContain('Reminders sent: 2')->assertSuccessful();
        $this->assertSame('Dear Nethmi, Chemistry February 2027: LKR 2,500.', collect($this->sms->sent)->firstWhere('to', '+94714445555')['message']);
        $this->assertNull($this->in(fn () => FeeReminder::query()->first()->sent_by));

        // Run twice the same day: nobody twice.
        $this->artisan('payments:remind-due')->expectsOutputToContain('Reminders sent: 0');

        // A locked site sends nothing.
        $this->site->forceFill(['status' => TeacherStatus::Locked])->save();
        $this->travelTo(CarbonImmutable::parse('2027-03-12 09:00', 'Asia/Colombo'));
        $this->artisan('payments:remind-due')->expectsOutputToContain('Reminders sent: 0');
    }
}
