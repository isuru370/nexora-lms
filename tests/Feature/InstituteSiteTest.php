<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Enums\SiteKind;
use App\Models\Offering;
use App\Models\Teacher;
use App\Models\User;
use App\Notifications\StaffInvitation;
use App\Tenancy\CurrentTeacher;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\BuildsTenant;
use Tests\TestCase;

/**
 * Phase 2: institute sites, their teachers (role instructor) and assistants.
 */
class InstituteSiteTest extends TestCase
{
    use BuildsTenant, RefreshDatabase;

    private Teacher $savidya;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        Notification::fake();
        Storage::fake('public');

        $this->savidya = $this->makeTeacher('savidya', ownerPhone: '+94770000100');
        $this->savidya->update(['kind' => SiteKind::Institute, 'display_name' => 'Savidya Institute']);
        $this->admin = $this->ownerOf($this->savidya);
    }

    private function makeInstructor(Teacher $site, string $name, string $phone, string $email, array $permissions = ['lessons' => true]): User
    {
        return User::create([
            'teacher_id' => $site->id,
            'role' => Role::Instructor,
            'name' => $name,
            'phone' => $phone,
            'email' => $email,
            'password' => 'password',
            'permissions' => $permissions,
            'status' => 'active',
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function staffForm(array $overrides = []): array
    {
        return array_merge([
            'role' => 'instructor',
            'name' => 'Nimal Perera',
            'phone' => '077 111 2222',
            'email' => 'Nimal@Example.com',
            'subject_line' => 'A/L Chemistry',
            'permissions' => ['lessons' => '1', 'payments' => '0'],
        ], $overrides);
    }

    public function test_super_admin_creates_an_institute_site(): void
    {
        $this->actingAs($this->makeSuperAdmin())
            ->post($this->centralUrl('admin/teachers'), [
                'kind' => 'institute',
                'display_name' => 'Apex Institute',
                'slug' => 'apex',
                'owner_name' => 'Apex Admin',
                'phone' => '0771234567',
                'email' => 'admin@apex.lk',
            ])
            ->assertRedirect();

        $site = Teacher::query()->where('slug', 'apex')->firstOrFail();
        $this->assertTrue($site->isInstitute());
        $this->assertSame('Institute admin', $site->owner()->firstOrFail()->roleLabel());
    }

    public function test_sites_are_teacher_sites_by_default(): void
    {
        $kasun = $this->makeTeacher('kasun')->refresh();

        $this->assertSame(SiteKind::Teacher, $kasun->kind);
        $this->assertFalse($kasun->isInstitute());
    }

    public function test_admin_adds_a_teacher_who_gets_a_link_and_must_set_a_password(): void
    {
        $this->actingAs($this->admin)
            ->post($this->tenantUrl('savidya', 'manage/staff'), $this->staffForm())
            ->assertRedirect($this->tenantUrl('savidya', 'manage/staff'))
            ->assertSessionHas('invite_link');

        $nimal = User::query()->where('email', 'nimal@example.com')->firstOrFail();
        $this->assertSame($this->savidya->id, $nimal->teacher_id);
        $this->assertSame(Role::Instructor, $nimal->role);
        $this->assertSame('+94771112222', $nimal->phone);
        $this->assertTrue($nimal->hasPermission('lessons'));
        $this->assertFalse($nimal->hasPermission('payments'));
        Notification::assertSentTo($nimal, StaffInvitation::class);

        // Nobody knows the password until the link is used.
        $this->post($this->tenantUrl('savidya', 'logout'));
        auth()->logout();
        $this->post($this->tenantUrl('savidya', 'manage/login'), ['login' => 'nimal@example.com', 'password' => 'password'])
            ->assertSessionHasErrors('login');
    }

    public function test_the_link_sets_the_password_and_logs_the_teacher_in(): void
    {
        $this->actingAs($this->admin)->post($this->tenantUrl('savidya', 'manage/staff'), $this->staffForm());
        $link = session('invite_link.link');
        auth()->logout();

        $this->post($link, ['password' => 'new-password-1', 'password_confirmation' => 'new-password-1'])
            ->assertRedirect($this->tenantUrl('savidya', 'manage'));

        $this->assertAuthenticatedAs(User::query()->where('email', 'nimal@example.com')->firstOrFail());
    }

    public function test_teacher_sites_can_add_assistants_but_not_teachers(): void
    {
        $kasun = $this->makeTeacher('kasun');

        $this->actingAs($this->ownerOf($kasun))
            ->post($this->tenantUrl('kasun', 'manage/staff'), $this->staffForm())
            ->assertSessionHasErrors('role');

        $this->actingAs($this->ownerOf($kasun))
            ->post($this->tenantUrl('kasun', 'manage/staff'), $this->staffForm(['role' => 'assistant']))
            ->assertSessionHasNoErrors();

        $this->assertSame(Role::Assistant, User::query()->where('email', 'nimal@example.com')->firstOrFail()->role);
    }

    public function test_only_the_owner_manages_staff(): void
    {
        $nimal = $this->makeInstructor($this->savidya, 'Nimal', '+94771112222', 'nimal@example.com');

        $this->actingAs($nimal)->get($this->tenantUrl('savidya', 'manage/staff'))->assertForbidden();
        $this->actingAs($nimal)->post($this->tenantUrl('savidya', 'manage/staff'), $this->staffForm([
            'email' => 'x@example.com', 'phone' => '0779999999',
        ]))->assertForbidden();
    }

    public function test_staff_of_another_site_cannot_be_opened(): void
    {
        $apex = $this->makeTeacher('apex', ownerPhone: '+94770000200');
        $apex->update(['kind' => SiteKind::Institute]);
        $other = $this->makeInstructor($apex, 'Other', '+94773334444', 'other@example.com');

        $this->actingAs($this->admin)->get($this->tenantUrl('savidya', "manage/staff/{$other->id}/edit"))->assertNotFound();
        $this->actingAs($this->admin)->put($this->tenantUrl('savidya', "manage/staff/{$other->id}/status"), ['active' => 0])->assertNotFound();
        // Not the owner either, nor a student.
        $this->actingAs($this->admin)->get($this->tenantUrl('savidya', "manage/staff/{$this->admin->id}/edit"))->assertNotFound();

        $this->assertSame('active', $other->fresh()->status);
    }

    public function test_the_same_mobile_cannot_be_used_twice_on_one_site(): void
    {
        $this->makeInstructor($this->savidya, 'Nimal', '+94771112222', 'nimal@example.com');

        $this->actingAs($this->admin)
            ->post($this->tenantUrl('savidya', 'manage/staff'), $this->staffForm(['email' => 'new@example.com']))
            ->assertSessionHasErrors('phone');
    }

    public function test_a_teacher_with_their_own_site_has_their_profile_copied_and_nothing_else(): void
    {
        $kasun = $this->makeTeacher('kasun', ownerPhone: '+94775556666');
        Storage::disk('public')->put('teachers/'.$kasun->id.'/photo-abc.jpg', 'jpeg-bytes');
        $kasun->update(['subject_line' => 'A/L Physics', 'bio' => 'Ten years of physics.', 'photo_path' => 'teachers/'.$kasun->id.'/photo-abc.jpg']);
        $kasunClass = $this->makeOffering($kasun, ['title' => 'Kasun Own Class']);

        $this->actingAs($this->admin)
            ->getJson($this->tenantUrl('savidya', 'manage/staff/lookup?phone=0775556666'))
            ->assertExactJson(['found' => true, 'site' => $kasun->display_name]);

        $this->actingAs($this->admin)
            ->post($this->tenantUrl('savidya', 'manage/staff'), $this->staffForm([
                'name' => 'Kasun Perera', 'phone' => '0775556666', 'email' => 'kasun@new.lk', 'subject_line' => '',
            ]))
            ->assertSessionHasNoErrors();

        $copy = User::query()->where('teacher_id', $this->savidya->id)->where('phone', '+94775556666')->firstOrFail();
        $this->assertSame('A/L Physics', $copy->subject_line);
        $this->assertSame('Ten years of physics.', $copy->bio);
        $this->assertNotNull($copy->photo_path);
        $this->assertStringStartsWith('teachers/'.$this->savidya->id.'/', $copy->photo_path);
        Storage::disk('public')->assertExists($copy->photo_path);

        // Their own site is untouched and its class is not visible to them here.
        $this->assertSame('teachers/'.$kasun->id.'/photo-abc.jpg', $kasun->fresh()->photo_path);
        $this->actingAs($copy)->get($this->tenantUrl('savidya', 'manage/classes'))
            ->assertOk()->assertDontSee('Kasun Own Class');
        $this->actingAs($copy)->get($this->tenantUrl('savidya', "manage/classes/{$kasunClass->id}"))->assertNotFound();
    }

    public function test_another_institutes_name_is_not_revealed(): void
    {
        $apex = $this->makeTeacher('apex', ownerPhone: '+94770000200');
        $apex->update(['kind' => SiteKind::Institute, 'display_name' => 'Apex Secret']);
        $this->makeInstructor($apex, 'Ruwan', '+94778889999', 'ruwan@example.com');

        $this->actingAs($this->admin)
            ->getJson($this->tenantUrl('savidya', 'manage/staff/lookup?email=ruwan@example.com'))
            ->assertExactJson(['found' => true, 'site' => null]);
    }

    public function test_an_institute_teacher_sees_and_manages_only_their_own_classes(): void
    {
        $nimal = $this->makeInstructor($this->savidya, 'Nimal', '+94771112222', 'nimal@example.com');
        $sunil = $this->makeInstructor($this->savidya, 'Sunil', '+94773334444', 'sunil@example.com');
        $mine = $this->makeOffering($this->savidya, ['title' => 'Nimal Chemistry', 'instructor_id' => $nimal->id]);
        $theirs = $this->makeOffering($this->savidya, ['title' => 'Sunil Biology', 'instructor_id' => $sunil->id]);

        $this->actingAs($nimal)->get($this->tenantUrl('savidya', 'manage/classes'))
            ->assertOk()->assertSee('Nimal Chemistry')->assertDontSee('Sunil Biology');

        $this->actingAs($nimal)->get($this->tenantUrl('savidya', "manage/classes/{$mine->id}"))->assertOk();
        $this->actingAs($nimal)->get($this->tenantUrl('savidya', "manage/classes/{$theirs->id}"))->assertNotFound();
        $this->actingAs($nimal)->get($this->tenantUrl('savidya', "manage/classes/{$theirs->id}/edit"))->assertNotFound();
        $this->actingAs($nimal)->get($this->tenantUrl('savidya', "manage/classes/{$theirs->id}/lessons/create"))->assertNotFound();
        $this->actingAs($nimal)->delete($this->tenantUrl('savidya', "manage/classes/{$theirs->id}"))->assertNotFound();
        $this->assertNotNull(Offering::withoutGlobalScopes()->find($theirs->id));

        // The admin sees both.
        $this->actingAs($this->admin)->get($this->tenantUrl('savidya', 'manage/classes'))
            ->assertSee('Nimal Chemistry')->assertSee('Sunil Biology');
    }

    public function test_a_class_made_by_an_institute_teacher_is_theirs(): void
    {
        $nimal = $this->makeInstructor($this->savidya, 'Nimal', '+94771112222', 'nimal@example.com');

        $this->actingAs($nimal)->post($this->tenantUrl('savidya', 'manage/classes'), [
            'type' => 'class', 'title' => 'Chemistry 2027', 'subject' => 'Chemistry', 'fee' => '2000',
            'old_lessons_access' => 'forever', 'past_lessons_access' => '0', 'grace_days' => '0', 'is_published' => '1',
            // Ignored: a teacher cannot give a class to someone else.
            'instructor_id' => $this->admin->id,
        ])->assertRedirect();

        $class = Offering::withoutGlobalScopes()->where('title', 'Chemistry 2027')->firstOrFail();
        $this->assertSame($nimal->id, $class->instructor_id);
    }

    public function test_the_admin_gives_a_class_to_a_teacher_of_this_institute_only(): void
    {
        $nimal = $this->makeInstructor($this->savidya, 'Nimal', '+94771112222', 'nimal@example.com');
        $apex = $this->makeTeacher('apex', ownerPhone: '+94770000200');
        $outsider = $this->makeInstructor($apex, 'Outsider', '+94775550000', 'out@example.com');
        $form = [
            'type' => 'class', 'title' => 'Physics 2027', 'subject' => 'Physics', 'fee' => '2000',
            'old_lessons_access' => 'forever', 'past_lessons_access' => '0', 'grace_days' => '0', 'is_published' => '1',
        ];

        $this->actingAs($this->admin)->post($this->tenantUrl('savidya', 'manage/classes'), [...$form, 'instructor_id' => $outsider->id])
            ->assertSessionHasErrors('instructor_id');

        $this->actingAs($this->admin)->post($this->tenantUrl('savidya', 'manage/classes'), [...$form, 'instructor_id' => $nimal->id, 'teacher_share' => '60', 'institute_share' => '40'])
            ->assertSessionHasNoErrors();

        $this->assertSame($nimal->id, Offering::withoutGlobalScopes()->where('title', 'Physics 2027')->value('instructor_id'));
    }

    public function test_a_deactivated_teacher_is_logged_out_and_cannot_log_in(): void
    {
        $nimal = $this->makeInstructor($this->savidya, 'Nimal', '+94771112222', 'nimal@example.com');

        $this->actingAs($this->admin)
            ->put($this->tenantUrl('savidya', "manage/staff/{$nimal->id}/status"), ['active' => 0])
            ->assertRedirect();
        $this->assertSame('inactive', $nimal->fresh()->status);

        $this->actingAs($nimal->fresh())->get($this->tenantUrl('savidya', 'manage'))->assertForbidden();
        $this->assertGuest();

        $this->post($this->tenantUrl('savidya', 'manage/login'), ['login' => 'nimal@example.com', 'password' => 'password'])
            ->assertSessionHasErrors('login');
    }

    public function test_an_institute_teacher_cannot_open_settings(): void
    {
        $nimal = $this->makeInstructor($this->savidya, 'Nimal', '+94771112222', 'nimal@example.com');

        $this->actingAs($nimal)->get($this->tenantUrl('savidya', 'manage'))->assertOk()->assertSee('Nimal');
        $this->actingAs($nimal)->get($this->tenantUrl('savidya', 'manage/settings'))->assertForbidden();
    }

    public function test_a_teacher_without_the_lessons_permission_cannot_open_classes(): void
    {
        $nimal = $this->makeInstructor($this->savidya, 'Nimal', '+94771112222', 'nimal@example.com', ['lessons' => false]);

        $this->actingAs($nimal)->get($this->tenantUrl('savidya', 'manage/classes'))->assertForbidden();
    }

    public function test_the_public_page_shows_the_institute_teachers_and_who_runs_each_class(): void
    {
        $nimal = $this->makeInstructor($this->savidya, 'Nimal Perera', '+94771112222', 'nimal@example.com');
        $nimal->update(['subject_line' => 'A/L Chemistry']);
        $this->makeInstructor($this->savidya, 'No Classes Yet', '+94773334444', 'none@example.com');
        $this->makeOffering($this->savidya, ['title' => 'Chemistry 2027', 'instructor_id' => $nimal->id]);
        $this->makeOffering($this->savidya, ['title' => 'Institute Seminar']);

        $this->get($this->tenantUrl('savidya'))
            ->assertOk()
            ->assertSee('Savidya Institute')
            ->assertSee('Our teachers')
            ->assertSee('Nimal Perera')
            ->assertSee('A/L Chemistry')
            ->assertSee('Chemistry 2027')
            ->assertSee('Institute Seminar')
            ->assertDontSee('No Classes Yet');
    }

    public function test_teacher_sites_look_as_before(): void
    {
        $kasun = $this->makeTeacher('kasun');
        $this->makeOffering($kasun, ['title' => 'Kasun Physics']);

        $this->get($this->tenantUrl('kasun'))->assertOk()->assertSee('Kasun Physics')->assertDontSee('Our teachers');
    }

    public function test_staff_pages_render(): void
    {
        $nimal = $this->makeInstructor($this->savidya, 'Nimal', '+94771112222', 'nimal@example.com');

        $this->actingAs($this->admin)->get($this->tenantUrl('savidya', 'manage/staff'))
            ->assertOk()->assertSee('Teachers & staff')->assertSee('Nimal');
        $this->actingAs($this->admin)->get($this->tenantUrl('savidya', 'manage/staff/create'))->assertOk()->assertSee('Add teacher');
        $this->actingAs($this->admin)->get($this->tenantUrl('savidya', "manage/staff/{$nimal->id}/edit"))->assertOk();
        $this->actingAs($this->admin)->get($this->tenantUrl('savidya', 'manage/classes/create'))
            ->assertOk()->assertSee('The institute (no teacher)');
    }

    public function test_staff_photo_upload(): void
    {
        $nimal = $this->makeInstructor($this->savidya, 'Nimal', '+94771112222', 'nimal@example.com');

        $this->actingAs($this->admin)->put($this->tenantUrl('savidya', "manage/staff/{$nimal->id}"), [
            'name' => 'Nimal P', 'phone' => '0771112222', 'email' => 'nimal@example.com',
            'photo' => UploadedFile::fake()->image('n.jpg', 300, 300),
            'permissions' => ['lessons' => '1', 'payments' => '1'],
        ])->assertSessionHasNoErrors();

        $nimal->refresh();
        $this->assertSame('Nimal P', $nimal->name);
        $this->assertTrue($nimal->hasPermission('payments'));
        Storage::disk('public')->assertExists($nimal->photo_path);
    }

    public function test_dashboard_numbers_for_an_institute_teacher_are_their_own(): void
    {
        $nimal = $this->makeInstructor($this->savidya, 'Nimal', '+94771112222', 'nimal@example.com');
        $mine = $this->makeOffering($this->savidya, ['instructor_id' => $nimal->id]);
        $this->makeOffering($this->savidya);
        $amaya = $this->makeStudent($this->savidya, '+94710000001', 'Amaya In Mine');
        $this->makeStudent($this->savidya, '+94710000002', 'Other Student');
        $this->enrol($amaya, $mine);

        $this->actingAs($nimal)->get($this->tenantUrl('savidya', 'manage'))
            ->assertOk()->assertSee('Amaya In Mine')->assertDontSee('Other Student');
    }

    public function test_isolation_helper_returns_the_right_site(): void
    {
        $this->assertSame($this->savidya->id, app(CurrentTeacher::class)->runAs($this->savidya, fn () => app(CurrentTeacher::class)->id()));
    }
}
