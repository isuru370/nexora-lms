<?php

namespace Tests\Feature;

use App\Enums\EnrolmentStatus;
use App\Enums\Role;
use App\Enums\SiteKind;
use App\Models\AccessOverride;
use App\Models\Enrolment;
use App\Models\Lesson;
use App\Models\Offering;
use App\Models\PaymentPeriod;
use App\Models\Teacher;
use App\Models\User;
use App\Services\Access\AccessService;
use App\Support\Month;
use App\Tenancy\CurrentTeacher;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\BuildsTenant;
use Tests\TestCase;

/**
 * Staff Students page: who sees which students, hidden mobiles for
 * institute teachers, free months, temporary access, block, join / leave.
 */
class StaffStudentsTest extends TestCase
{
    use BuildsTenant, RefreshDatabase;

    private Teacher $site;

    private User $admin;

    private User $nimal;

    private User $sunil;

    private Offering $chemistry;

    private Offering $biology;

    private User $amaya;

    private User $kavindu;

    protected function setUp(): void
    {
        parent::setUp();

        $this->site = $this->makeTeacher('apex', ownerPhone: '+94770000100');
        $this->site->update(['kind' => SiteKind::Institute]);
        $this->admin = $this->ownerOf($this->site);
        $this->nimal = $this->instructor('Nimal', '+94771110001');
        $this->sunil = $this->instructor('Sunil', '+94771110002');
        $this->chemistry = $this->makeOffering($this->site, ['title' => 'Chemistry 2027', 'instructor_id' => $this->nimal->id]);
        $this->biology = $this->makeOffering($this->site, ['title' => 'Biology 2027', 'instructor_id' => $this->sunil->id]);
        $this->amaya = $this->makeStudent($this->site, '+94712223333', 'Amaya Silva');
        $this->kavindu = $this->makeStudent($this->site, '+94714445555', 'Kavindu Perera');
        $this->enrol($this->amaya, $this->chemistry);
        $this->enrol($this->kavindu, $this->biology);
    }

    private function instructor(string $name, string $phone, array $permissions = ['lessons' => true, 'students' => true]): User
    {
        return User::create([
            'teacher_id' => $this->site->id, 'role' => Role::Instructor, 'name' => $name, 'phone' => $phone,
            'email' => strtolower($name).'@example.com', 'password' => 'password', 'permissions' => $permissions, 'status' => 'active',
        ]);
    }

    private function sid(User $student): int
    {
        return app(CurrentTeacher::class)->runAs($this->site, fn () => (int) $student->student()->value('id'));
    }

    private function url(string $path): string
    {
        return $this->tenantUrl('apex', 'manage/'.$path);
    }

    private function enrolmentOf(User $student, Offering $offering): Enrolment
    {
        return app(CurrentTeacher::class)->runAs($this->site, fn () => Enrolment::query()
            ->where('student_id', $student->student()->value('id'))->where('offering_id', $offering->id)->firstOrFail());
    }

    public function test_the_admin_sees_all_students_with_mobiles(): void
    {
        $this->actingAs($this->admin)->get($this->url('students'))
            ->assertOk()->assertSee('Amaya Silva')->assertSee('Kavindu Perera')->assertSee('071 222 3333');
    }

    public function test_an_institute_teacher_sees_only_their_students_without_mobiles(): void
    {
        $this->actingAs($this->nimal)->get($this->url('students'))
            ->assertOk()->assertSee('Amaya Silva')->assertDontSee('Kavindu Perera')->assertDontSee('071 222 3333');

        $this->actingAs($this->nimal)->get($this->url('students/'.$this->sid($this->amaya)))
            ->assertOk()->assertSee('Chemistry 2027')->assertDontSee('071 222 3333')->assertDontSee('Edit details');

        $this->actingAs($this->nimal)->get($this->url('students/'.$this->sid($this->kavindu)))->assertNotFound();
    }

    public function test_an_institute_teacher_cannot_search_by_mobile(): void
    {
        $this->actingAs($this->nimal)->get($this->url('students?q=0712223333'))
            ->assertOk()->assertDontSee('Amaya Silva');

        $this->actingAs($this->admin)->get($this->url('students?q=0712223333'))
            ->assertOk()->assertSee('Amaya Silva')->assertDontSee('Kavindu Perera');
    }

    public function test_the_students_permission_is_needed(): void
    {
        $noStudents = $this->instructor('Ruwan', '+94771110003', ['lessons' => true]);

        $this->actingAs($noStudents)->get($this->url('students'))->assertForbidden();
    }

    public function test_filters_by_class_and_paid_this_month(): void
    {
        $enrolment = $this->enrolmentOf($this->amaya, $this->chemistry);
        $this->payMonth($enrolment, Month::current());

        $this->actingAs($this->admin)->get($this->url('students?class='.$this->biology->id))
            ->assertSee('Kavindu Perera')->assertDontSee('Amaya Silva');
        $this->actingAs($this->admin)->get($this->url('students?paid=yes'))
            ->assertSee('Amaya Silva')->assertDontSee('Kavindu Perera');
        $this->actingAs($this->admin)->get($this->url('students?paid=no'))
            ->assertSee('Kavindu Perera')->assertDontSee('Amaya Silva');
    }

    public function test_a_free_month_opens_the_lessons_of_that_month(): void
    {
        $enrolment = $this->enrolmentOf($this->amaya, $this->chemistry);
        $lesson = $this->makeLesson($this->chemistry, ['visibility' => 'paid', 'month' => Month::current()]);
        $this->assertFalse($this->canWatch($this->amaya, $lesson));

        $this->actingAs($this->nimal)->post($this->url("enrolments/{$enrolment->id}/free"), ['month' => Month::current()])
            ->assertSessionHasNoErrors();

        $this->assertTrue($this->canWatch($this->amaya, $lesson));
        $period = app(CurrentTeacher::class)->runAs($this->site, fn () => PaymentPeriod::query()->where('enrolment_id', $enrolment->id)->firstOrFail());
        $this->assertSame(PaymentPeriod::SOURCE_FREE, $period->source);
        $this->assertSame($this->nimal->id, $period->granted_by);

        // Taking it back closes it again.
        $this->actingAs($this->nimal)->delete($this->url("enrolments/{$enrolment->id}/free/{$period->id}"))->assertRedirect();
        $this->assertFalse($this->canWatch($this->amaya, $lesson));
    }

    public function test_a_paid_month_cannot_be_taken_back_as_free(): void
    {
        $enrolment = $this->enrolmentOf($this->amaya, $this->chemistry);
        $period = $this->payMonth($enrolment, Month::current());

        $this->actingAs($this->admin)->delete($this->url("enrolments/{$enrolment->id}/free/{$period->id}"))->assertNotFound();
        $this->actingAs($this->admin)->post($this->url("enrolments/{$enrolment->id}/free"), ['month' => Month::current()])
            ->assertSessionHasErrors('month');
    }

    public function test_free_months_only_for_recent_months(): void
    {
        $enrolment = $this->enrolmentOf($this->amaya, $this->chemistry);

        $this->actingAs($this->admin)->post($this->url("enrolments/{$enrolment->id}/free"), ['month' => '2020-01'])
            ->assertSessionHasErrors('month');
    }

    public function test_temporary_access_and_block(): void
    {
        $enrolment = $this->enrolmentOf($this->amaya, $this->chemistry);
        $lesson = $this->makeLesson($this->chemistry, ['visibility' => 'paid', 'month' => Month::current()]);

        $this->actingAs($this->nimal)->post($this->url("enrolments/{$enrolment->id}/override"), [
            'type' => 'grant', 'until' => Month::today()->addDays(5)->toDateString(), 'reason' => 'Pays on the 10th',
        ])->assertSessionHasNoErrors();
        $this->assertTrue($this->canWatch($this->amaya, $lesson));

        $this->actingAs($this->nimal)->post($this->url("enrolments/{$enrolment->id}/override"), ['type' => 'block'])
            ->assertSessionHasNoErrors();
        $this->assertFalse($this->canWatch($this->amaya, $lesson));

        $block = app(CurrentTeacher::class)->runAs($this->site, fn () => AccessOverride::query()->where('type', 'block')->firstOrFail());
        $this->actingAs($this->nimal)->delete($this->url("enrolments/{$enrolment->id}/override/{$block->id}"))->assertRedirect();
        $this->assertTrue($this->canWatch($this->amaya, $lesson));
    }

    public function test_temporary_access_needs_a_near_future_date(): void
    {
        $enrolment = $this->enrolmentOf($this->amaya, $this->chemistry);

        $this->actingAs($this->admin)->post($this->url("enrolments/{$enrolment->id}/override"), ['type' => 'grant'])
            ->assertSessionHasErrors('until');
        $this->actingAs($this->admin)->post($this->url("enrolments/{$enrolment->id}/override"), [
            'type' => 'grant', 'until' => Month::today()->addYear()->toDateString(),
        ])->assertSessionHasErrors('until');
    }

    public function test_an_institute_teacher_cannot_change_another_teachers_class(): void
    {
        $enrolment = $this->enrolmentOf($this->kavindu, $this->biology);

        $this->actingAs($this->nimal)->post($this->url("enrolments/{$enrolment->id}/free"), ['month' => Month::current()])->assertNotFound();
        $this->actingAs($this->nimal)->post($this->url("enrolments/{$enrolment->id}/override"), ['type' => 'block'])->assertNotFound();
        $this->actingAs($this->nimal)->put($this->url("enrolments/{$enrolment->id}/status"), ['active' => 0])->assertNotFound();
        $this->actingAs($this->nimal)->post($this->url('students/'.$this->sid($this->amaya).'/enrol'), ['offering_id' => $this->biology->id])->assertNotFound();

        $this->assertSame(EnrolmentStatus::Active, $enrolment->fresh()->status);
    }

    public function test_staff_add_a_student_to_a_class_and_remove_them(): void
    {
        $this->actingAs($this->admin)->post($this->url('students/'.$this->sid($this->amaya).'/enrol'), ['offering_id' => $this->biology->id])
            ->assertSessionHasNoErrors();
        $enrolment = $this->enrolmentOf($this->amaya, $this->biology);
        $this->assertSame(EnrolmentStatus::Active, $enrolment->status);

        $this->actingAs($this->admin)->put($this->url("enrolments/{$enrolment->id}/status"), ['active' => 0])->assertRedirect();
        $this->assertSame(EnrolmentStatus::Cancelled, $enrolment->fresh()->status);
    }

    public function test_the_admin_edits_details_but_an_institute_teacher_cannot(): void
    {
        $id = $this->sid($this->amaya);

        $this->actingAs($this->nimal)->put($this->url("students/{$id}"), ['name' => 'Hacked'])->assertForbidden();

        $this->actingAs($this->admin)->put($this->url("students/{$id}"), ['name' => 'Amaya S. Silva', 'school' => 'Visakha', 'grade' => '2028 A/L'])
            ->assertSessionHasNoErrors();
        $this->assertSame('Amaya S. Silva', $this->amaya->fresh()->name);
        $this->assertSame('+94712223333', $this->amaya->fresh()->phone);
    }

    public function test_only_the_owner_deactivates_and_makes_password_links(): void
    {
        $id = $this->sid($this->amaya);

        $this->actingAs($this->nimal)->put($this->url("students/{$id}/status"), ['active' => 0])->assertForbidden();
        $this->actingAs($this->nimal)->post($this->url("students/{$id}/reset-link"))->assertForbidden();

        $this->actingAs($this->admin)->post($this->url("students/{$id}/reset-link"))->assertSessionHas('reset_link');
        $link = session('reset_link');
        auth()->logout();

        $this->post($link, ['password' => 'fresh-pass-1', 'password_confirmation' => 'fresh-pass-1'])
            ->assertRedirect($this->tenantUrl('apex', 'dashboard'));
        $this->assertAuthenticatedAs($this->amaya->fresh());

        // The link works once.
        auth()->logout();
        $this->post($link, ['password' => 'again-pass-1', 'password_confirmation' => 'again-pass-1'])->assertForbidden();

        $this->actingAs($this->admin)->put($this->url("students/{$id}/status"), ['active' => 0])->assertRedirect();
        $this->assertSame('inactive', $this->amaya->fresh()->status);
    }

    public function test_a_student_password_link_does_not_work_on_another_site(): void
    {
        $this->makeTeacher('other', ownerPhone: '+94770000999');
        $this->actingAs($this->admin)->post($this->url('students/'.$this->sid($this->amaya).'/reset-link'));
        $link = str_replace('apex.', 'other.', session('reset_link'));
        auth()->logout();

        $this->get($link)->assertForbidden();
    }

    public function test_pages_render_on_the_month_grid(): void
    {
        $enrolment = $this->enrolmentOf($this->amaya, $this->chemistry);
        $this->payMonth($enrolment, Month::current());

        $this->actingAs($this->admin)->get($this->url('students/'.$this->sid($this->amaya)))
            ->assertOk()->assertSee(Month::label(Month::current()))->assertSee('Paid')->assertSee('Edit details')->assertSee('New password link');
        $this->actingAs($this->admin)->get($this->url('students?q=Amaya'))->assertOk()->assertSee('Amaya Silva');
        $this->actingAs($this->admin)->get($this->url(''))->assertOk()->assertSee('All students');
    }

    private function canWatch(User $student, Lesson $lesson): bool
    {
        return app(CurrentTeacher::class)->runAs($this->site, fn () => app(AccessService::class)
            ->canWatch($student->student()->first(), $lesson->fresh())->allowed);
    }
}
