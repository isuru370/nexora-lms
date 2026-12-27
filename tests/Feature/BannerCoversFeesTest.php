<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Enums\SiteKind;
use App\Models\Banner;
use App\Models\Enrolment;
use App\Models\Offering;
use App\Models\OfferingFee;
use App\Models\Teacher;
use App\Models\User;
use App\Services\Access\AccessService;
use App\Support\Month;
use App\Tenancy\CurrentTeacher;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\BuildsTenant;
use Tests\TestCase;

/**
 * Dashboard banner, teachers row, class pictures, other fees and free cards.
 */
class BannerCoversFeesTest extends TestCase
{
    use BuildsTenant, RefreshDatabase;

    private Teacher $site;

    private User $admin;

    private User $nimal;

    private Offering $chemistry;

    private User $amaya;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('public');
        $this->site = $this->makeTeacher('apex', ownerPhone: '+94770000100');
        $this->site->update(['kind' => SiteKind::Institute]);
        $this->admin = $this->ownerOf($this->site);
        $this->nimal = User::create([
            'teacher_id' => $this->site->id, 'role' => Role::Instructor, 'name' => 'Nimal Perera', 'phone' => '+94771110001',
            'email' => 'nimal@example.com', 'password' => 'password', 'status' => 'active',
            'permissions' => ['lessons' => true, 'students' => true], 'subject_line' => 'A/L Chemistry',
        ]);
        $this->chemistry = $this->makeOffering($this->site, ['title' => 'Chemistry 2027', 'instructor_id' => $this->nimal->id, 'fee' => 2500]);
        $this->amaya = $this->makeStudent($this->site, '+94712223333', 'Amaya Silva');
        $this->enrol($this->amaya, $this->chemistry);
    }

    private function classForm(array $overrides = []): array
    {
        return array_merge([
            'title' => 'Chemistry 2027', 'subject' => 'Chemistry', 'fee' => '2,500',
            'old_lessons_access' => 'forever', 'past_lessons_access' => '0', 'grace_days' => '0', 'is_published' => '1',
            'instructor_id' => $this->nimal->id, 'teacher_share' => '70', 'institute_share' => '30',
        ], $overrides);
    }

    private function enrolment(): Enrolment
    {
        return app(CurrentTeacher::class)->runAs($this->site, fn () => Enrolment::query()->with('feeOption', 'offering')->firstOrFail());
    }

    private function banners()
    {
        return app(CurrentTeacher::class)->runAs($this->site, fn () => Banner::query()->ordered()->get());
    }

    private function addBanner(array $fields = [])
    {
        return $this->actingAs($this->admin)->post($this->tenantUrl('apex', 'manage/settings/banners'), [
            'image' => UploadedFile::fake()->image('b.jpg', 2000, 700), 'link_type' => 'none', 'is_active' => '1', ...$fields,
        ]);
    }

    public function test_owner_adds_banners_with_quick_links_and_students_see_a_slider(): void
    {
        $this->addBanner(['link_type' => 'url', 'url' => 'https://apex.example.com/seminar', 'button_text' => 'Register'])->assertSessionHasNoErrors();
        $this->addBanner(['link_type' => 'class', 'offering_id' => $this->chemistry->id])->assertSessionHasNoErrors();
        $this->addBanner(['link_type' => 'page', 'page' => 'live'])->assertSessionHasNoErrors();

        [$first, $second, $third] = $this->banners()->all();
        Storage::disk('public')->assertExists($first->image_path);
        [$w, $h] = getimagesizefromstring(Storage::disk('public')->get($first->image_path));
        $this->assertSame([1600, 500], [$w, $h]);
        $this->assertNull($second->url); // only the chosen kind of link is kept

        $this->actingAs($this->amaya)->get($this->tenantUrl('apex', 'dashboard'))->assertOk()
            ->assertSee($first->imageUrl())->assertSee('https://apex.example.com/seminar')->assertSee('Register')
            ->assertSee($this->tenantUrl('apex', 'classes/'.$this->chemistry->slug))
            ->assertSee($this->tenantUrl('apex', 'live'))
            ->assertSee('aria-roledescription="carousel"', false);
    }

    public function test_banners_are_ordered_switched_off_dated_and_limited_to_five(): void
    {
        $this->addBanner();
        $this->addBanner(['ends_on' => now()->subDay()->toDateString()]); // already over
        [$a, $b] = $this->banners()->all();

        $this->actingAs($this->admin)->put($this->tenantUrl('apex', "manage/settings/banners/{$b->id}/move"), ['direction' => 'up']);
        $this->assertSame([$b->id, $a->id], $this->banners()->pluck('id')->all());

        $this->actingAs($this->admin)->put($this->tenantUrl('apex', "manage/settings/banners/{$a->id}/toggle"));
        $this->actingAs($this->amaya)->get($this->tenantUrl('apex', 'dashboard'))->assertOk()
            ->assertDontSee($a->imageUrl())->assertDontSee($b->imageUrl());

        foreach (range(1, 3) as $n) {
            $this->addBanner()->assertSessionHasNoErrors();
        }
        $this->addBanner()->assertSessionHasErrors('banner');
        $this->assertCount(5, $this->banners());

        $this->actingAs($this->admin)->delete($this->tenantUrl('apex', "manage/settings/banners/{$a->id}"));
        Storage::disk('public')->assertMissing($a->image_path);
    }

    public function test_bad_banners_are_refused(): void
    {
        $this->actingAs($this->admin)->post($this->tenantUrl('apex', 'manage/settings/banners'), [
            'image' => UploadedFile::fake()->image('b.jpg', 300, 100), 'link_type' => 'none',
        ])->assertSessionHasErrors('image');
        $this->addBanner(['link_type' => 'class'])->assertSessionHasErrors('offering_id');
        $this->addBanner(['link_type' => 'url', 'url' => 'not a link'])->assertSessionHasErrors('url');

        // Only the owner.
        $this->actingAs($this->nimal)->get($this->tenantUrl('apex', 'manage/settings/banners/create'))->assertForbidden();
    }

    public function test_the_dashboard_lists_the_institute_teachers_and_links_to_their_classes(): void
    {
        $sunil = User::create([
            'teacher_id' => $this->site->id, 'role' => Role::Instructor, 'name' => 'Sunil No Class', 'phone' => '+94771110002',
            'email' => 'sunil@example.com', 'password' => 'password', 'status' => 'active', 'permissions' => [],
        ]);
        $this->makeOffering($this->site, ['title' => 'Institute Seminar']);

        $this->actingAs($this->amaya)->get($this->tenantUrl('apex', 'dashboard'))
            ->assertOk()->assertSee('Our teachers')->assertSee('Nimal Perera')->assertDontSee('Sunil No Class');

        $this->actingAs($this->amaya)->get($this->tenantUrl('apex', 'my-classes?teacher='.$this->nimal->id))
            ->assertOk()->assertSee('Nimal Perera')->assertSee('Chemistry 2027')->assertDontSee('Institute Seminar');

        // Not a teacher of this site: shows everything, as without the filter.
        $this->actingAs($this->amaya)->get($this->tenantUrl('apex', 'my-classes?teacher='.$sunil->id + 999))
            ->assertOk()->assertSee('Institute Seminar');
    }

    public function test_a_class_gets_a_16_by_9_picture(): void
    {
        $this->actingAs($this->admin)->put($this->tenantUrl('apex', "manage/classes/{$this->chemistry->id}"), $this->classForm([
            'cover' => UploadedFile::fake()->image('c.png', 1000, 1000),
        ]))->assertSessionHasNoErrors();

        $path = $this->chemistry->fresh()->cover_path;
        Storage::disk('public')->assertExists($path);
        [$w, $h] = getimagesizefromstring(Storage::disk('public')->get($path));
        $this->assertSame([1280, 720], [$w, $h]);

        $this->get($this->tenantUrl('apex'))->assertSee($this->chemistry->fresh()->coverUrl());
    }

    public function test_the_owner_adds_edits_and_removes_other_fees(): void
    {
        $this->actingAs($this->admin)->put($this->tenantUrl('apex', "manage/classes/{$this->chemistry->id}"), $this->classForm([
            'fees_sent' => '1',
            'fees' => [
                ['id' => '', 'name' => 'Sibling discount', 'amount' => '2,000'],
                ['id' => '', 'name' => 'Free card', 'amount' => '0'],
            ],
        ]))->assertSessionHasNoErrors();

        $fees = app(CurrentTeacher::class)->runAs($this->site, fn () => OfferingFee::query()->orderBy('sort')->get());
        $this->assertSame(['Sibling discount', 'Free card'], $fees->pluck('name')->all());
        $this->assertSame('2000.00', $fees[0]->amount);
        $this->assertTrue($fees[1]->isFreeCard());

        // Rename the first, drop the second.
        $this->actingAs($this->admin)->put($this->tenantUrl('apex', "manage/classes/{$this->chemistry->id}"), $this->classForm([
            'fees_sent' => '1',
            'fees' => [['id' => (string) $fees[0]->id, 'name' => 'Brother / sister', 'amount' => '1800']],
        ]))->assertSessionHasNoErrors();

        $left = app(CurrentTeacher::class)->runAs($this->site, fn () => OfferingFee::query()->get());
        $this->assertCount(1, $left);
        $this->assertSame($fees[0]->id, $left[0]->id);
        $this->assertSame('Brother / sister', $left[0]->name);
    }

    public function test_an_institute_teacher_cannot_set_other_fees(): void
    {
        $this->actingAs($this->nimal)->put($this->tenantUrl('apex', "manage/classes/{$this->chemistry->id}"), $this->classForm([
            'fees_sent' => '1',
            'fees' => [['id' => '', 'name' => 'Sneaky', 'amount' => '1']],
        ]))->assertSessionHasNoErrors();

        $this->assertSame(0, app(CurrentTeacher::class)->runAs($this->site, fn () => OfferingFee::query()->count()));
        $this->actingAs($this->nimal)->get($this->tenantUrl('apex', "manage/classes/{$this->chemistry->id}/edit"))
            ->assertOk()->assertDontSee('Other fees');
    }

    public function test_a_new_student_is_on_the_class_fee_and_the_owner_gives_another(): void
    {
        $discount = app(CurrentTeacher::class)->runAs($this->site, fn () => $this->chemistry->fees()->create(['name' => 'Sibling discount', 'amount' => 2000]));
        $enrolment = $this->enrolment();
        $this->assertNull($enrolment->offering_fee_id);
        $this->assertSame(2500.0, $enrolment->feeAmount());

        $this->actingAs($this->admin)->put($this->tenantUrl('apex', "manage/enrolments/{$enrolment->id}/fee"), ['offering_fee_id' => $discount->id])
            ->assertSessionHasNoErrors();
        $this->assertSame(2000.0, $this->enrolment()->feeAmount());

        // The student sees their own fee on the class page.
        $this->actingAs($this->amaya)->get($this->tenantUrl('apex', 'classes/'.$this->chemistry->slug))
            ->assertOk()->assertSee('Your fee')->assertSee('Sibling discount');

        // Back to the class fee.
        $this->actingAs($this->admin)->put($this->tenantUrl('apex', "manage/enrolments/{$enrolment->id}/fee"), ['offering_fee_id' => ''])
            ->assertSessionHasNoErrors();
        $this->assertSame(2500.0, $this->enrolment()->feeAmount());
    }

    public function test_only_owner_and_assistants_change_a_students_fee(): void
    {
        $discount = app(CurrentTeacher::class)->runAs($this->site, fn () => $this->chemistry->fees()->create(['name' => 'Sibling discount', 'amount' => 2000]));
        $enrolment = $this->enrolment();

        $this->actingAs($this->nimal)->put($this->tenantUrl('apex', "manage/enrolments/{$enrolment->id}/fee"), ['offering_fee_id' => $discount->id])
            ->assertForbidden();
        $this->assertNull($this->enrolment()->offering_fee_id);
    }

    public function test_a_fee_of_another_class_cannot_be_given(): void
    {
        $biology = $this->makeOffering($this->site, ['title' => 'Biology']);
        $other = app(CurrentTeacher::class)->runAs($this->site, fn () => $biology->fees()->create(['name' => 'Bio discount', 'amount' => 100]));

        $this->actingAs($this->admin)->put($this->tenantUrl('apex', "manage/enrolments/{$this->enrolment()->id}/fee"), ['offering_fee_id' => $other->id])
            ->assertSessionHasErrors('offering_fee_id');
    }

    public function test_a_free_card_opens_every_month_without_paying(): void
    {
        $card = app(CurrentTeacher::class)->runAs($this->site, fn () => $this->chemistry->fees()->create(['name' => 'Free card', 'amount' => 0]));
        $lesson = $this->makeLesson($this->chemistry, ['visibility' => 'paid', 'month' => Month::previous(Month::current())]);
        $canWatch = fn () => app(CurrentTeacher::class)->runAs($this->site, fn () => app(AccessService::class)
            ->canWatch($this->amaya->student()->first(), $lesson->fresh())->allowed);

        $this->assertFalse($canWatch());

        $this->actingAs($this->admin)->put($this->tenantUrl('apex', "manage/enrolments/{$this->enrolment()->id}/fee"), ['offering_fee_id' => $card->id]);
        $this->assertTrue($canWatch());

        $this->actingAs($this->admin)->get($this->tenantUrl('apex', 'manage/students/'.app(CurrentTeacher::class)->runAs($this->site, fn () => $this->amaya->student()->value('id'))))
            ->assertOk()->assertSee('Free card');
    }

    public function test_removing_a_fee_puts_its_students_back_on_the_class_fee(): void
    {
        $discount = app(CurrentTeacher::class)->runAs($this->site, fn () => $this->chemistry->fees()->create(['name' => 'Sibling discount', 'amount' => 2000]));
        $this->actingAs($this->admin)->put($this->tenantUrl('apex', "manage/enrolments/{$this->enrolment()->id}/fee"), ['offering_fee_id' => $discount->id]);

        $this->actingAs($this->admin)->put($this->tenantUrl('apex', "manage/classes/{$this->chemistry->id}"), $this->classForm(['fees_sent' => '1']))
            ->assertSessionHasNoErrors();

        $this->assertNull($this->enrolment()->offering_fee_id);
        $this->assertSame(2500.0, $this->enrolment()->feeAmount());
    }
}
