<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Enums\SiteKind;
use App\Models\Student;
use App\Models\Teacher;
use App\Models\User;
use App\Services\Sms\SmsSender;
use App\Tenancy\CurrentTeacher;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\BuildsTenant;
use Tests\Fakes\FakeSms;
use Tests\TestCase;

/**
 * A student's profile, and changing the login mobile / email with a code.
 */
class StudentProfileTest extends TestCase
{
    use BuildsTenant, RefreshDatabase;

    private Teacher $site;

    private User $amaya;

    private FakeSms $sms;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('public');
        $this->sms = new FakeSms;
        $this->app->instance(SmsSender::class, $this->sms);

        $this->site = $this->makeTeacher('apex');
        $this->site->update(['kind' => SiteKind::Institute]);
        $this->amaya = $this->makeStudent($this->site, '+94712223333', 'Amaya Silva');
    }

    private function url(string $path): string
    {
        return $this->tenantUrl('apex', $path);
    }

    private function student(): Student
    {
        return app(CurrentTeacher::class)->runAs($this->site, fn () => Student::query()->where('user_id', $this->amaya->id)->firstOrFail());
    }

    private function profile(array $fields = [])
    {
        return $this->actingAs($this->amaya)->put($this->url('profile'), [
            'date_of_birth' => '2008-04-12', 'nic' => '2008 1031 2345', 'address' => '12, Temple Road, Kandy', 'district' => 'Kandy',
            'whatsapp' => '077 555 1234', 'school' => 'Mahamaya', 'grade' => '2027 A/L',
            'guardian_name' => 'Nimali Silva', 'guardian_relation' => 'mother', 'guardian_phone' => '0771112222', ...$fields,
        ]);
    }

    public function test_the_student_fills_the_profile_and_nic_and_address_are_encrypted(): void
    {
        $this->actingAs($this->amaya)->get($this->url('profile'))->assertOk()->assertSee('My details');
        $this->profile(['photo' => UploadedFile::fake()->image('me.jpg', 600, 600), 'name' => 'Hacked'])->assertSessionHasNoErrors();

        $s = $this->student();
        $this->assertSame('200810312345', $s->nic);
        $this->assertSame('+94775551234', $s->whatsapp);
        $this->assertSame('+94771112222', $s->guardian_phone);
        $this->assertSame('2008-04-12', $s->date_of_birth->toDateString());
        $this->assertSame(100, $s->profilePercent());
        $this->assertSame('Amaya Silva', $this->amaya->fresh()->name); // the name is the institute's

        $raw = DB::table('students')->where('id', $s->id)->first();
        $this->assertStringNotContainsString('2008103', (string) $raw->nic);
        $this->assertStringNotContainsString('Temple', (string) $raw->address);
    }

    public function test_bad_profile_values_are_refused(): void
    {
        $this->profile(['nic' => '12345'])->assertSessionHasErrors('nic');
        $this->profile(['guardian_phone' => '12'])->assertSessionHasErrors('guardian_phone');
        $this->profile(['district' => 'Atlantis'])->assertSessionHasErrors('district');
        $this->profile(['date_of_birth' => now()->addDay()->toDateString()])->assertSessionHasErrors('date_of_birth');
    }

    public function test_changing_the_mobile_needs_the_password_and_a_code_to_the_new_number(): void
    {
        $this->actingAs($this->amaya)->post($this->url('profile/contact'), ['channel' => 'sms', 'phone' => '0779998888', 'password' => 'wrong'])
            ->assertSessionHasErrors('password');

        $this->actingAs($this->amaya)->post($this->url('profile/contact'), ['channel' => 'sms', 'phone' => '0779998888', 'password' => 'password'])
            ->assertSessionHasNoErrors();
        $this->assertSame('+94712223333', $this->amaya->fresh()->phone); // not yet
        $code = $this->sms->lastCodeFor('+94779998888');

        $this->actingAs($this->amaya)->post($this->url('profile/contact/confirm'), ['code' => '000000'])->assertSessionHasErrors('code');
        $this->actingAs($this->amaya)->post($this->url('profile/contact/confirm'), ['code' => $code])->assertSessionHasNoErrors();

        $this->assertSame('+94779998888', $this->amaya->fresh()->phone);
        $this->assertNotNull($this->sms->lastMessageTo('+94712223333')); // the old number is told
    }

    public function test_adding_and_removing_an_email_with_a_code(): void
    {
        Notification::fake();

        $this->actingAs($this->amaya)->post($this->url('profile/contact'), ['channel' => 'email', 'email' => 'Amaya@Example.com', 'password' => 'password'])
            ->assertSessionHasNoErrors();
        $row = DB::table('verification_codes')->where('destination', 'amaya@example.com')->latest('id')->first();
        $this->assertNotNull($row);

        // The code is only stored hashed: put a known one for the test.
        DB::table('verification_codes')->where('id', $row->id)->update(['code_hash' => bcrypt('123456')]);
        $this->actingAs($this->amaya)->post($this->url('profile/contact/confirm'), ['code' => '123456'])->assertSessionHasNoErrors();
        $this->assertSame('amaya@example.com', $this->amaya->fresh()->email);

        // The email can go only when the mobile was checked.
        $this->amaya->forceFill(['phone_verified_at' => null])->save();
        $this->actingAs($this->amaya)->delete($this->url('profile/email'), ['password' => 'password'])->assertSessionHasErrors('password');
        $this->amaya->forceFill(['phone_verified_at' => now()])->save();
        $this->actingAs($this->amaya)->delete($this->url('profile/email'), ['password' => 'password'])->assertSessionHasNoErrors();
        $this->assertNull($this->amaya->fresh()->email);
    }

    public function test_staff_change_contacts_directly_and_teachers_never_see_them(): void
    {
        $owner = $this->ownerOf($this->site);
        $nimal = User::create([
            'teacher_id' => $this->site->id, 'role' => Role::Instructor, 'name' => 'Nimal', 'phone' => '+94771110001',
            'email' => 'nimal@example.com', 'password' => 'password', 'status' => 'active', 'permissions' => ['students' => true],
        ]);
        $chemistry = $this->makeOffering($this->site, ['instructor_id' => $nimal->id]);
        $this->enrol($this->amaya, $chemistry);
        $this->profile()->assertSessionHasNoErrors();
        $id = $this->student()->id;

        $this->actingAs($owner)->get($this->url("manage/students/{$id}"))->assertOk()->assertSee('Nimali Silva')->assertSee('077 111 2222');
        $this->actingAs($nimal)->get($this->url("manage/students/{$id}"))->assertOk()
            ->assertDontSee('Nimali Silva')->assertDontSee('077 111 2222')->assertDontSee('200810312345')->assertDontSee('Temple Road');

        $this->actingAs($owner)->put($this->url("manage/students/{$id}"), ['name' => 'Amaya Silva', 'phone' => '0776665555', 'email' => ''])
            ->assertSessionHasNoErrors();
        $this->assertSame('+94776665555', $this->amaya->fresh()->phone);
        $this->assertSame('Kandy', $this->student()->district); // fields not on the request stay
        $this->assertTrue(DB::table('audit_logs')->where('action', 'student.phone_changed')->exists());
    }
}
