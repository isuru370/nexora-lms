<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Enums\SiteKind;
use App\Models\Enrolment;
use App\Models\LiveSession;
use App\Models\Offering;
use App\Models\Payment;
use App\Models\PaymentPeriod;
use App\Models\Teacher;
use App\Models\User;
use App\Tenancy\CurrentTeacher;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\BuildsTenant;
use Tests\TestCase;

/**
 * The staff dashboard: to-do items, this month's numbers, today's live
 * classes, classes and what is new; money only for those allowed.
 */
class DashboardTest extends TestCase
{
    use BuildsTenant, RefreshDatabase;

    private Teacher $site;

    private User $owner;

    private User $ruwan;

    private Offering $chemistry;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->travelTo(CarbonImmutable::parse('2027-02-01 10:00', 'Asia/Colombo'));

        $this->site = $this->makeTeacher('apex');
        $this->site->forceFill(['kind' => SiteKind::Institute])->save();
        $this->owner = $this->ownerOf($this->site);
        $this->ruwan = User::create([
            'teacher_id' => $this->site->id, 'role' => Role::Instructor, 'name' => 'Ruwan Jayasinghe', 'phone' => '+94771110001',
            'password' => 'password', 'status' => 'active', 'permissions' => ['lessons' => true, 'students' => true],
        ]);
        $this->chemistry = $this->makeOffering($this->site, ['title' => 'Chemistry', 'fee' => 2500, 'instructor_id' => $this->ruwan->id, 'teacher_share' => 70]);
        $this->makeOffering($this->site, ['title' => 'Physics', 'fee' => 2000]);

        foreach (['+94712223333' => 'Amaya', '+94714445555' => 'Nethmi', '+94716667777' => 'Kavindu', '+94718889999' => 'Dilan'] as $phone => $name) {
            $this->enrol($this->makeStudent($this->site, $phone, $name), $this->chemistry);
        }
        $this->travelTo(CarbonImmutable::parse('2027-02-10 09:00', 'Asia/Colombo'));

        $amaya = $this->student('+94712223333');
        $this->actingAs($this->owner)->post($this->url("manage/students/{$amaya->id}/take-payment"), ['lines' => [$this->enrolmentOf($amaya) => ['2027-02']], 'method' => 'cash']);
        $nethmi = User::query()->where('phone', '+94714445555')->first();
        $this->actingAs($nethmi)->post($this->url('pay'), ['lines' => [$this->enrolmentOf($this->student('+94714445555')) => ['2027-02']], 'slip' => UploadedFile::fake()->image('s.jpg', 600, 900)]);

        $this->in(fn () => LiveSession::create(['offering_id' => $this->chemistry->id,
            'starts_at' => CarbonImmutable::parse('2027-02-10 16:00', 'Asia/Colombo')->utc(), 'ends_at' => CarbonImmutable::parse('2027-02-10 18:00', 'Asia/Colombo')->utc()]));
    }

    private function in(callable $fn): mixed
    {
        return app(CurrentTeacher::class)->runAs($this->site, $fn);
    }

    private function url(string $path): string
    {
        return $this->tenantUrl('apex', $path);
    }

    private function student(string $phone)
    {
        return $this->in(fn () => User::query()->where('phone', $phone)->firstOrFail()->student()->firstOrFail());
    }

    private function enrolmentOf($student): int
    {
        return $this->in(fn () => Enrolment::query()->where('student_id', $student->id)->value('id'));
    }

    public function test_the_owner_sees_what_to_do_and_the_months_money(): void
    {
        $res = $this->actingAs($this->owner)->get($this->url('manage'))->assertOk();
        $res->assertSee('Good morning')->assertSee('Free trial')
            ->assertSee('1 slips to check')            // Nethmi's slip
            ->assertSee('2 students have not paid February') // Kavindu, Dilan (Nethmi is waiting)
            ->assertSee('25%')                         // 1 of 4 paid
            ->assertSee('LKR 2,500')                   // collected
            ->assertSee('4:00 PM')->assertSee('Start')  // today's live class
            ->assertSee('REC-00001')->assertSee('Dilan')
            ->assertSee('New class')->assertSee('Take a payment');
        $this->assertSame(25, $res->viewData('collectionPct'));
        $this->assertSame(['slips' => 1, 'unpaid' => 2, 'recordings' => 0], $res->viewData('attention'));
    }

    public function test_a_teacher_sees_own_classes_without_money(): void
    {
        $res = $this->actingAs($this->ruwan)->get($this->url('manage'))->assertOk();
        $res->assertSee('Chemistry')->assertDontSee('Physics')
            ->assertDontSee('slips to check')->assertDontSee('REC-00001')->assertDontSee('Collected in')->assertDontSee('Take a payment')
            ->assertDontSee('071 222 3333')->assertSee('Start');
        $this->assertSame([], array_diff_key($res->viewData('attention'), ['recordings' => 0]));

        // With "see payments", paid / not paid per class, still no money.
        $this->site->forceFill(['teacher_settings' => ['see_payments' => true]])->save();
        $this->actingAs($this->ruwan)->get($this->url('manage'))->assertSee('2 students have not paid February')->assertSee('25%')->assertDontSee('REC-00001');
    }

    public function test_when_everything_is_done_it_says_so(): void
    {
        $this->in(fn () => Enrolment::query()->get()->each(fn ($e) => PaymentPeriod::query()->firstOrCreate(
            ['enrolment_id' => $e->id, 'month' => '2027-02'], ['source' => 'manual'])));
        $this->in(fn () => Payment::query()->pending()->update(['status' => 'rejected']));

        $this->actingAs($this->owner)->get($this->url('manage'))->assertSee('All done for now');
    }
}
