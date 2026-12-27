<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Enums\SiteKind;
use App\Models\Announcement;
use App\Models\Offering;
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
 * Announcements: to everyone, classes or chosen students; who may send
 * what; what each student sees; read counts.
 */
class AnnouncementsTest extends TestCase
{
    use BuildsTenant, RefreshDatabase;

    private Teacher $site;

    private User $owner;

    private User $ruwan;

    private User $amaya;

    private User $nethmi;

    private User $kavindu;

    private Offering $chemistry;

    private Offering $physics;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('public');
        $this->travelTo(CarbonImmutable::parse('2027-02-10 10:00', 'Asia/Colombo'));

        $this->site = $this->makeTeacher('apex');
        $this->site->forceFill(['kind' => SiteKind::Institute])->save();
        $this->owner = $this->ownerOf($this->site);
        $this->ruwan = User::create([
            'teacher_id' => $this->site->id, 'role' => Role::Instructor, 'name' => 'Ruwan', 'phone' => '+94771110001',
            'password' => 'password', 'status' => 'active', 'permissions' => ['lessons' => true, 'students' => true, 'announcements' => true],
        ]);
        $this->chemistry = $this->makeOffering($this->site, ['title' => 'Chemistry', 'instructor_id' => $this->ruwan->id]);
        $this->physics = $this->makeOffering($this->site, ['title' => 'Physics']);
        $this->amaya = $this->makeStudent($this->site, '+94712223333', 'Amaya');
        $this->nethmi = $this->makeStudent($this->site, '+94714445555', 'Nethmi');
        $this->kavindu = $this->makeStudent($this->site, '+94716667777', 'Kavindu');
        $this->enrol($this->amaya, $this->chemistry);
        $this->enrol($this->nethmi, $this->physics);
    }

    private function url(string $path): string
    {
        return $this->tenantUrl('apex', $path);
    }

    private function sid(User $user): int
    {
        return app(CurrentTeacher::class)->runAs($this->site, fn () => $user->student()->first()->id);
    }

    private function send(User $by, array $data)
    {
        return $this->actingAs($by)->post($this->url('manage/announcements'), $data + ['link_type' => 'none']);
    }

    private function last(): Announcement
    {
        return app(CurrentTeacher::class)->runAs($this->site, fn () => Announcement::query()->latest('id')->firstOrFail());
    }

    public function test_everyone_classes_and_chosen_students_each_reach_the_right_students(): void
    {
        $this->send($this->owner, ['audience' => 'all', 'title' => 'Holiday on Monday'])->assertSessionHasNoErrors();
        $this->send($this->owner, ['audience' => 'classes', 'classes' => [$this->physics->id], 'title' => 'Physics paper class'])->assertSessionHasNoErrors();
        $this->send($this->owner, ['audience' => 'students', 'students' => [$this->sid($this->kavindu)], 'title' => 'Kavindu please call the office'])->assertSessionHasNoErrors();

        $this->actingAs($this->nethmi)->get($this->url('announcements'))->assertOk()
            ->assertSee('Holiday on Monday')->assertSee('Physics paper class')->assertDontSee('Kavindu please call');
        $this->actingAs($this->amaya)->get($this->url('announcements'))
            ->assertSee('Holiday on Monday')->assertDontSee('Physics paper class')->assertDontSee('Kavindu please call');
        $this->actingAs($this->kavindu)->get($this->url('announcements'))
            ->assertSee('Kavindu please call')->assertDontSee('Physics paper class');

        // Opening someone else's by its link: not found.
        $mine = $this->last();
        $this->actingAs($this->amaya)->get($this->url("announcements/{$mine->id}"))->assertNotFound();
        $this->actingAs($this->kavindu)->get($this->url("announcements/{$mine->id}"))->assertOk();
    }

    public function test_the_bell_counts_unread_and_reading_clears_it(): void
    {
        $this->send($this->owner, ['audience' => 'all', 'title' => 'First']);
        $this->send($this->owner, ['audience' => 'all', 'title' => 'Second', 'body' => "Line one\nSee https://example.com/form now", 'is_pinned' => '1']);

        $this->actingAs($this->amaya)->get($this->url('dashboard'))->assertOk()
            ->assertSee('2 new announcements')->assertSee('Second')->assertSee('Pinned');

        $page = $this->actingAs($this->amaya)->get($this->url('announcements'))->assertOk()->getContent();
        $this->assertStringContainsString('<a href="https://example.com/form" target="_blank" rel="noopener nofollow"', $page);
        $this->assertStringContainsString('Line one<br>', $page);

        $this->actingAs($this->amaya)->get($this->url('dashboard'))->assertDontSee('new announcements');

        $a = $this->last();
        $this->actingAs($this->owner)->get($this->url("manage/announcements/{$a->id}"))->assertOk()->assertSee('1 <span', false)->assertSee('/ 3');
    }

    public function test_scheduled_and_ended_ones_are_hidden(): void
    {
        $this->send($this->owner, ['audience' => 'all', 'title' => 'Tomorrow news', 'publish_at' => '2027-02-11T07:00'])
            ->assertSessionHasNoErrors();
        $this->actingAs($this->amaya)->get($this->url('announcements'))->assertDontSee('Tomorrow news');
        $this->actingAs($this->owner)->get($this->url('manage/announcements'))->assertSee('Scheduled');

        $this->travelTo(CarbonImmutable::parse('2027-02-11 07:01', 'Asia/Colombo'));
        $this->actingAs($this->amaya)->get($this->url('announcements'))->assertSee('Tomorrow news');

        $this->send($this->owner, ['audience' => 'all', 'title' => 'Only today', 'expires_on' => '2027-02-11']);
        $this->actingAs($this->amaya)->get($this->url('announcements'))->assertSee('Only today');
        $this->travelTo(CarbonImmutable::parse('2027-02-12 08:00', 'Asia/Colombo'));
        $this->actingAs($this->amaya)->get($this->url('announcements'))->assertDontSee('Only today');

        $this->send($this->owner, ['audience' => 'all', 'title' => 'Bad', 'expires_on' => '2027-01-01'])->assertSessionHasErrors('expires_on');
    }

    public function test_a_teacher_sends_only_to_own_classes_and_their_students(): void
    {
        $this->send($this->ruwan, ['audience' => 'all', 'title' => 'x'])->assertSessionHasErrors('audience');
        $this->send($this->ruwan, ['audience' => 'classes', 'classes' => [$this->physics->id], 'title' => 'x'])->assertSessionHasErrors('classes.0');
        $this->send($this->ruwan, ['audience' => 'students', 'students' => [$this->sid($this->nethmi)], 'title' => 'x'])->assertSessionHasErrors('students');

        $this->send($this->ruwan, ['audience' => 'classes', 'classes' => [$this->chemistry->id], 'title' => 'Chemistry test on Friday'])->assertSessionHasNoErrors();
        $this->send($this->ruwan, ['audience' => 'students', 'students' => [$this->sid($this->amaya)], 'title' => 'Amaya well done'])->assertSessionHasNoErrors();
        $this->actingAs($this->amaya)->get($this->url('announcements'))->assertSee('Chemistry test on Friday')->assertSee('Amaya well done');

        // The student search finds only his students, and never a phone number.
        $this->actingAs($this->ruwan)->getJson($this->url('manage/announcements/students?q=Ama'))->assertOk()->assertJsonCount(1)
            ->assertJsonFragment(['name' => 'Amaya'])->assertJsonMissing(['phone' => '+94712223333']);
        $this->actingAs($this->ruwan)->getJson($this->url('manage/announcements/students?q=Neth'))->assertJsonCount(0);

        // He sees and changes only his own.
        $this->send($this->owner, ['audience' => 'all', 'title' => 'Office news']);
        $office = $this->last();
        $this->actingAs($this->ruwan)->get($this->url('manage/announcements'))->assertSee('Chemistry test on Friday')->assertDontSee('Office news');
        $this->actingAs($this->ruwan)->get($this->url("manage/announcements/{$office->id}/edit"))->assertNotFound();
        $this->actingAs($this->ruwan)->delete($this->url("manage/announcements/{$office->id}"))->assertNotFound();

        // Without the permission: no announcements at all.
        $this->ruwan->update(['permissions' => ['lessons' => true, 'students' => true]]);
        $this->actingAs($this->ruwan)->get($this->url('manage/announcements'))->assertForbidden();
    }

    public function test_one_student_from_their_page_with_a_picture_and_a_button(): void
    {
        $sid = $this->sid($this->amaya);
        $this->actingAs($this->owner)->get($this->url("manage/students/{$sid}"))->assertSee('Send a message');
        $this->actingAs($this->owner)->get($this->url("manage/announcements/create?student={$sid}"))->assertOk()->assertSee('Amaya');

        $this->send($this->owner, [
            'audience' => 'students', 'students' => [$sid], 'title' => 'Your seminar seat',
            'image' => UploadedFile::fake()->image('seat.jpg', 1200, 800),
            'link_type' => 'class', 'offering_id' => $this->chemistry->id, 'button_text' => 'Open class',
        ])->assertSessionHasNoErrors();
        $a = $this->last();
        Storage::disk('public')->assertExists($a->image_path);

        $this->actingAs($this->amaya)->get($this->url("announcements/{$a->id}"))->assertOk()
            ->assertSee('Open class')->assertSee("classes/{$this->chemistry->slug}", false);

        $this->actingAs($this->owner)->delete($this->url("manage/announcements/{$a->id}"))->assertRedirect();
        Storage::disk('public')->assertMissing($a->image_path);
        $this->actingAs($this->amaya)->get($this->url('announcements'))->assertDontSee('Your seminar seat');
    }

    public function test_class_page_shows_its_announcements_and_sites_stay_apart(): void
    {
        $this->send($this->owner, ['audience' => 'classes', 'classes' => [$this->chemistry->id], 'title' => 'Bring a calculator']);
        $this->actingAs($this->amaya)->get($this->url("classes/{$this->chemistry->slug}"))->assertSee('Bring a calculator');

        $other = $this->makeTeacher('other');
        $stranger = $this->makeStudent($other, '+94719990000', 'Stranger');
        $this->actingAs($stranger)->get($this->tenantUrl('other', 'announcements'))->assertOk()->assertDontSee('Bring a calculator');
        $this->actingAs($stranger)->get($this->tenantUrl('other', "announcements/{$this->last()->id}"))->assertNotFound();
    }
}
