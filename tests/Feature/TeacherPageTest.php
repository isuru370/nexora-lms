<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Enums\SiteKind;
use App\Models\Offering;
use App\Models\Teacher;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\BuildsTenant;
use Tests\TestCase;

/**
 * An institute teacher's public page, the admin's fields and "My profile".
 */
class TeacherPageTest extends TestCase
{
    use BuildsTenant, RefreshDatabase;

    private Teacher $site;

    private User $admin;

    private User $ruwan;

    private Offering $chemistry;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('public');

        $this->site = $this->makeTeacher('apex');
        $this->site->update(['kind' => SiteKind::Institute]);
        $this->admin = $this->ownerOf($this->site);
        $this->ruwan = User::create([
            'teacher_id' => $this->site->id, 'role' => Role::Instructor, 'name' => 'Ruwan Jayasinghe', 'phone' => '+94771110001',
            'email' => 'ruwan@example.com', 'password' => 'password', 'status' => 'active', 'permissions' => ['lessons' => true],
            'subject_line' => 'A/L Chemistry', 'about' => 'Twelve years of A/L Chemistry.', 'qualifications' => 'BSc (Hons) Chemistry',
        ]);
        $this->chemistry = $this->makeOffering($this->site, ['title' => 'Chemistry 2027', 'instructor_id' => $this->ruwan->id]);
    }

    private function page(string $path = 'teachers/ruwan-jayasinghe')
    {
        return $this->get($this->tenantUrl('apex', $path));
    }

    public function test_everyone_sees_the_teacher_page_with_classes_and_free_videos_only(): void
    {
        $this->assertSame('ruwan-jayasinghe', $this->ruwan->profile_slug);
        $free = $this->makeLesson($this->chemistry, ['title' => 'Free sample lesson', 'visibility' => 'public']);
        $this->makeLesson($this->chemistry, ['title' => 'Paid lesson', 'visibility' => 'paid']);
        $draft = $this->makeOffering($this->site, ['title' => 'Hidden draft', 'instructor_id' => $this->ruwan->id, 'is_published' => false]);
        $this->makeLesson($draft, ['title' => 'Draft free lesson', 'visibility' => 'public']);

        $this->page()->assertOk() // not logged in
            ->assertSee('Ruwan Jayasinghe')->assertSee('BSc (Hons) Chemistry')->assertSee('Twelve years of A/L Chemistry.')
            ->assertSee('Chemistry 2027')->assertSee('Free sample lesson')->assertSee($this->tenantUrl('apex', 'lessons/'.$free->id))
            ->assertDontSee('Paid lesson')->assertDontSee('Hidden draft')->assertDontSee('Draft free lesson')
            ->assertDontSee('+94771110001')->assertDontSee('ruwan@example.com');

        // Links to it: the site's Our teachers and the class page.
        $this->page('')->assertSee($this->tenantUrl('apex', 'teachers/ruwan-jayasinghe'));
        $this->page('classes/'.$this->chemistry->slug)->assertSee($this->tenantUrl('apex', 'teachers/ruwan-jayasinghe'));
    }

    public function test_a_hidden_or_inactive_teacher_has_no_page(): void
    {
        $this->ruwan->update(['show_on_site' => false]);
        $this->page()->assertNotFound();
        $this->page('')->assertDontSee($this->tenantUrl('apex', 'teachers/ruwan-jayasinghe')); // class cards still name the teacher

        $this->ruwan->update(['show_on_site' => true, 'status' => 'inactive']);
        $this->page()->assertNotFound();

        $this->page('teachers/nobody')->assertNotFound();
        $other = $this->makeTeacher('kasun');
        $this->get($this->tenantUrl('kasun', 'teachers/ruwan-jayasinghe'))->assertNotFound(); // another site
    }

    public function test_the_admin_fills_the_page_when_adding_a_teacher(): void
    {
        $this->actingAs($this->admin)->post($this->tenantUrl('apex', 'manage/staff'), [
            'role' => 'instructor', 'name' => 'Dilini Fernando', 'phone' => '0771110002', 'email' => 'dilini@example.com',
            'qualifications' => 'BSc Physics', 'about' => 'Physics made simple.', 'youtube_url' => 'https://youtube.com/@dilini',
            'cover' => UploadedFile::fake()->image('c.jpg', 2000, 700), 'show_on_site' => '1',
        ])->assertSessionHasNoErrors();

        $dilini = User::query()->where('email', 'dilini@example.com')->firstOrFail();
        $this->assertSame('dilini-fernando', $dilini->profile_slug);
        $this->assertSame('BSc Physics', $dilini->qualifications);
        [$w, $h] = getimagesizefromstring(Storage::disk('public')->get($dilini->cover_path));
        $this->assertSame([1600, 500], [$w, $h]);

        $this->actingAs($this->admin)->post($this->tenantUrl('apex', 'manage/staff'), [
            'role' => 'instructor', 'name' => 'Bad Link', 'phone' => '0771110003', 'email' => 'bad@example.com', 'youtube_url' => 'https://evil.example.com',
        ])->assertSessionHasErrors('youtube_url');
    }

    public function test_the_teacher_edits_their_own_page_but_not_the_switch(): void
    {
        $this->actingAs($this->ruwan)->get($this->tenantUrl('apex', 'manage/my-profile'))->assertOk()->assertSee('Your page');

        $this->actingAs($this->ruwan)->put($this->tenantUrl('apex', 'manage/my-profile'), [
            'subject_line' => 'A/L Chemistry · Sinhala', 'bio' => 'Short.', 'about' => 'New about.', 'qualifications' => 'MSc',
            'facebook_url' => 'https://facebook.com/ruwan', 'show_on_site' => '0', 'name' => 'Hacked',
        ])->assertSessionHasNoErrors();

        $this->ruwan->refresh();
        $this->assertSame('New about.', $this->ruwan->about);
        $this->assertSame('MSc', $this->ruwan->qualifications);
        $this->assertTrue($this->ruwan->show_on_site);
        $this->assertSame('Ruwan Jayasinghe', $this->ruwan->name);

        // Only institute teachers have this page.
        $this->actingAs($this->admin)->get($this->tenantUrl('apex', 'manage/my-profile'))->assertForbidden();
    }
}
