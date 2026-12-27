<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Enums\SiteKind;
use App\Models\Teacher;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Tests\Concerns\BuildsTenant;
use Tests\TestCase;

/**
 * Connecting an institute to its Nexora and bringing teachers online.
 * Nexora is faked: GET {url}/api/lms/teachers with X-Lms-Key.
 */
class NexoraImportTest extends TestCase
{
    use BuildsTenant, RefreshDatabase;

    private const URL = 'http://nexora.test';

    private const KEY = 'a-long-test-key-1234567890';

    private Teacher $site;

    private User $owner;

    private array $teachers;

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
        $this->site = $this->makeTeacher('apex');
        $this->site->forceFill(['kind' => SiteKind::Institute])->save();
        $this->owner = $this->ownerOf($this->site);

        $this->teachers = [
            ['id' => 11, 'custom_id' => 'T11', 'name' => 'Ruwan Jayasinghe', 'initials' => 'R.', 'mobile' => '0771110001', 'email' => 'ruwan@test.lk',
                'qualifications' => 'BSc Chemistry', 'experience' => '12 years of A/L Chemistry', 'subjects' => ['Chemistry'], 'is_active' => true],
            ['id' => 12, 'custom_id' => 'T12', 'name' => 'Dilini Fernando', 'mobile' => '0772220002', 'email' => null,
                'qualifications' => null, 'experience' => null, 'subjects' => ['Biology', 'Science'], 'is_active' => true],
            ['id' => 13, 'custom_id' => 'T13', 'name' => 'Old Teacher', 'mobile' => '0773330003', 'email' => 'old@test.lk', 'subjects' => [], 'is_active' => false],
            ['id' => 14, 'custom_id' => 'T14', 'name' => 'No Mobile', 'mobile' => null, 'email' => 'nm@test.lk', 'subjects' => [], 'is_active' => true],
        ];
        Http::fake(function ($request) {
            if ($request->url() !== self::URL.'/api/lms/teachers' || $request->header('X-Lms-Key')[0] !== self::KEY) {
                return Http::response(['message' => 'Not found'], 404);
            }

            return Http::response(['success' => true, 'data' => $this->teachers]);
        });
    }

    private function url(string $path): string
    {
        return $this->tenantUrl('apex', $path);
    }

    private function makeInstructor(Teacher $site, string $name, string $phone, string $email): User
    {
        return User::create([
            'teacher_id' => $site->id, 'role' => Role::Instructor, 'name' => $name, 'phone' => $phone, 'email' => $email,
            'password' => 'password', 'status' => 'active', 'permissions' => ['lessons' => true],
        ]);
    }

    private function connect(string $key = self::KEY)
    {
        return $this->actingAs($this->owner)->put($this->url('manage/settings/teachers/nexora'), ['nexora_url' => self::URL, 'nexora_key' => $key]);
    }

    public function test_the_owner_connects_and_tests_and_the_key_stays_secret(): void
    {
        $this->connect('short')->assertSessionHasErrors('nexora_key');
        $this->connect()->assertSessionHasNoErrors();

        $raw = \DB::table('teachers')->where('id', $this->site->id)->value('nexora_key');
        $this->assertNotSame(self::KEY, $raw); // encrypted
        $this->assertSame(self::KEY, $this->site->fresh()->nexora_key);
        $this->actingAs($this->owner)->get($this->url('manage/settings/teachers'))->assertSee('Saved. Type a new one to change it.')->assertDontSee(self::KEY);

        $this->actingAs($this->owner)->post($this->url('manage/settings/teachers/nexora/test'))->assertSessionHas('status', 'Connected. Nexora has 4 teachers.');

        // Saving without a key keeps the old one.
        $this->actingAs($this->owner)->put($this->url('manage/settings/teachers/nexora'), ['nexora_url' => self::URL.'/'])->assertSessionHasNoErrors();
        $this->assertSame([self::URL, self::KEY], [$this->site->fresh()->nexora_url, $this->site->fresh()->nexora_key]);

        // A wrong key: Nexora says no.
        $this->connect('a-wrong-key-but-long-enough');
        $this->actingAs($this->owner)->post($this->url('manage/settings/teachers/nexora/test'))
            ->assertSessionHasErrors(['nexora' => 'Nexora said no: the key is wrong, or the "lms" feature is off there.']);
    }

    public function test_teachers_are_brought_online_once_without_private_details(): void
    {
        $this->connect();
        $page = $this->actingAs($this->owner)->get($this->url('manage/staff/nexora'))->assertOk();
        $page->assertSee('Ruwan Jayasinghe')->assertSee('Dilini Fernando')->assertSee('Inactive in Nexora')->assertSee('No valid mobile number in Nexora.');

        // Dilini has no email in Nexora: she needs one typed.
        $this->actingAs($this->owner)->post($this->url('manage/staff/nexora'), ['teachers' => [11, 12, 14]])
            ->assertRedirect()->assertSessionHas('status', fn ($s) => str_contains($s, '1 added') && str_contains($s, 'Dilini Fernando: needs an email') && str_contains($s, 'No Mobile'));

        $ruwan = User::query()->where('teacher_id', $this->site->id)->where('nexora_teacher_id', 11)->firstOrFail();
        $this->assertSame([Role::Instructor, '+94771110001', 'ruwan@test.lk', 'Chemistry', 'BSc Chemistry', '12 years of A/L Chemistry', true, true],
            [$ruwan->role, $ruwan->phone, $ruwan->email, $ruwan->subject_line, $ruwan->qualifications, $ruwan->about, $ruwan->nexora_active, $ruwan->hasPermission('lessons')]);
        $this->assertFalse($ruwan->hasPermission('payments'));

        $this->actingAs($this->owner)->post($this->url('manage/staff/nexora'), ['teachers' => [12], 'emails' => [12 => 'Dilini@Test.lk']])->assertSessionHas('status', fn ($s) => str_contains($s, '1 added'));
        $this->assertSame('dilini@test.lk', User::query()->where('nexora_teacher_id', 12)->value('email'));
        $this->assertSame('Biology · Science', User::query()->where('nexora_teacher_id', 12)->value('subject_line'));

        // Again: nothing is added twice.
        $this->actingAs($this->owner)->post($this->url('manage/staff/nexora'), ['teachers' => [11]])->assertSessionHas('status', fn ($s) => str_contains($s, '0 added'));
        $this->assertSame(1, User::query()->where('nexora_teacher_id', 11)->count());
        $this->actingAs($this->owner)->get($this->url('manage/staff'))->assertSee('From Nexora')->assertSee('Import from Nexora');
    }

    public function test_a_teacher_already_here_is_linked_and_someone_elses_mobile_is_blocked(): void
    {
        $this->connect();
        $mine = $this->makeInstructor($this->site, 'Ruwan J', '+94771110001', 'other@test.lk');
        $this->makeStudent($this->site, '+94772220002', 'A student with Dilini\'s number');

        $this->actingAs($this->owner)->get($this->url('manage/staff/nexora'))
            ->assertSee('Already a teacher here (Ruwan J): will be linked')->assertSee('This mobile or email is A student with Dilini');

        $this->actingAs($this->owner)->post($this->url('manage/staff/nexora'), ['teachers' => [11, 12], 'emails' => [12 => 'd@test.lk']])
            ->assertSessionHas('status', fn ($s) => str_contains($s, '0 added, 1 linked'));
        $this->assertSame(11, $mine->fresh()->nexora_teacher_id);
        $this->assertSame('Ruwan J', $mine->fresh()->name); // name kept
        $this->assertNull(User::query()->where('nexora_teacher_id', 12)->first());
    }

    public function test_update_from_nexora_refreshes_details_and_marks_inactive(): void
    {
        $this->connect();
        $this->actingAs($this->owner)->post($this->url('manage/staff/nexora'), ['teachers' => [11]]);

        $this->teachers[0]['name'] = 'Ruwan K. Jayasinghe';
        $this->teachers[0]['subjects'] = ['Chemistry', 'Physics'];
        $this->teachers[0]['is_active'] = false;
        $this->teachers[0]['mobile'] = '0779999999'; // login mobile is not changed

        $this->actingAs($this->owner)->post($this->url('manage/staff/nexora/update'))->assertSessionHas('status', '1 teachers updated from Nexora.');
        $u = User::query()->where('nexora_teacher_id', 11)->first();
        $this->assertSame(['Ruwan K. Jayasinghe', 'Chemistry · Physics', false, '+94771110001'], [$u->name, $u->subject_line, $u->nexora_active, $u->phone]);
        $this->actingAs($this->owner)->get($this->url('manage/staff'))->assertSee('Inactive in Nexora');
        $this->assertSame('active', $u->status->value ?? $u->status); // not blocked by itself
    }

    public function test_only_an_institute_owner_and_disconnect(): void
    {
        $this->connect();
        $ruwan = $this->makeInstructor($this->site, 'Ruwan', '+94771110009', 'r9@test.lk');
        $this->actingAs($ruwan)->get($this->url('manage/staff/nexora'))->assertForbidden();

        $solo = $this->makeTeacher('solo');
        $this->actingAs($this->ownerOf($solo))->get($this->tenantUrl('solo', 'manage/staff/nexora'))->assertNotFound();

        $this->actingAs($this->owner)->delete($this->url('manage/settings/teachers/nexora'))->assertRedirect();
        $this->assertNull($this->site->fresh()->nexora_key);
        $this->actingAs($this->owner)->get($this->url('manage/staff/nexora'))->assertRedirect();
    }
}
