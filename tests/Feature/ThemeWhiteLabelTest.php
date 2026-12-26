<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Enums\SiteKind;
use App\Models\Teacher;
use App\Models\User;
use App\Notifications\StaffInvitation;
use App\Support\Theme;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\BuildsTenant;
use Tests\TestCase;

/**
 * A site's own colours everywhere, and no platform name on its pages or emails.
 */
class ThemeWhiteLabelTest extends TestCase
{
    use BuildsTenant, RefreshDatabase;

    private Teacher $site;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();

        $this->site = $this->makeTeacher('savidya');
        $this->site->forceFill(['kind' => SiteKind::Institute, 'display_name' => 'Savidya Institute'])->save();
        $this->owner = $this->ownerOf($this->site);
    }

    private function look(array $colours)
    {
        return $this->actingAs($this->owner)->put($this->tenantUrl('savidya', 'manage/settings'), ['section' => 'look', 'banner_link' => '', ...$colours]);
    }

    public function test_the_owner_picks_two_colours_and_every_page_uses_them(): void
    {
        $this->look(['brand_color' => '#2563eb', 'sidebar_color' => '#172554'])->assertSessionHasNoErrors();

        $this->site->refresh();
        $this->assertSame('#2563eb', $this->site->brand_color);
        $this->assertSame('#172554', $this->site->sidebar_color);

        $css = Theme::for($this->site)->css();
        $this->assertStringContainsString('--color-accent-600: #2563eb', $css);
        $this->assertStringContainsString('--color-ink-900: #172554', $css);

        foreach (['manage', 'manage/settings/look'] as $path) {
            $this->actingAs($this->owner)->get($this->tenantUrl('savidya', $path))->assertOk()->assertSee('--color-ink-900: #172554', false);
        }

        auth()->logout();
        foreach (['', 'login', 'manage/login'] as $path) {
            $this->get($this->tenantUrl('savidya', $path))->assertOk()->assertSee('--color-ink-900: #172554', false);
        }
    }

    public function test_colours_too_light_for_white_text_are_refused(): void
    {
        $this->look(['brand_color' => '#fde047', 'sidebar_color' => '#172554'])->assertSessionHasErrors('brand_color');
        $this->look(['brand_color' => '#2563eb', 'sidebar_color' => '#94a3b8'])->assertSessionHasErrors('sidebar_color');

        foreach (Theme::PRESETS as [, $main, $sidebar]) {
            $this->look(['brand_color' => $main, 'sidebar_color' => $sidebar])->assertSessionHasNoErrors();
        }
    }

    public function test_site_pages_show_the_site_never_the_platform(): void
    {
        foreach (['', 'login', 'manage/login', 'register'] as $path) {
            $page = $this->get($this->tenantUrl('savidya', $path))->assertOk();
            $page->assertDontSee('NexoraLMS')->assertDontSee('nexora-icon')->assertSee('Savidya Institute');
        }

        $this->actingAs($this->owner)->get($this->tenantUrl('savidya', 'manage/settings/zoom'))->assertOk()->assertDontSee('NexoraLMS');
    }

    public function test_the_super_admin_can_show_powered_by_on_one_site(): void
    {
        $admin = $this->makeSuperAdmin();

        $this->actingAs($admin)->put($this->centralUrl("admin/teachers/{$this->site->id}/powered-by"), ['show' => '1'])->assertRedirect();
        $this->assertTrue($this->site->fresh()->showsPoweredBy());
        $this->get($this->tenantUrl('savidya', ''))->assertSee('Powered by');

        $this->actingAs($admin)->put($this->centralUrl("admin/teachers/{$this->site->id}/powered-by"), ['show' => '0'])->assertRedirect();
        $this->assertFalse($this->site->fresh()->showsPoweredBy());

        // Only the Super Admin.
        $this->actingAs($this->owner)->put($this->centralUrl("admin/teachers/{$this->site->id}/powered-by"), ['show' => '1']);
        $this->assertFalse($this->site->fresh()->showsPoweredBy());
    }

    public function test_staff_emails_come_from_the_site(): void
    {
        $member = User::create([
            'teacher_id' => $this->site->id, 'role' => Role::Instructor, 'name' => 'Nimal', 'phone' => '+94771110001',
            'email' => 'nimal@example.com', 'password' => 'password', 'status' => 'active',
        ]);

        $mail = (new StaffInvitation($this->site, 'https://example.com/x'))->toMail($member);
        $this->assertSame('Savidya Institute added you', $mail->subject);
        $this->assertStringNotContainsString('Nexora', $mail->salutation);
    }
}
