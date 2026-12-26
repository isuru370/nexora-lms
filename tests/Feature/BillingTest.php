<?php

namespace Tests\Feature;

use App\Enums\TeacherStatus;
use App\Models\Invoice;
use App\Models\PlatformSetting;
use App\Models\Teacher;
use App\Notifications\BillingNotice;
use App\Services\Auth\PasswordLinks;
use App\Services\Billing\Billing;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\Concerns\BuildsTenant;
use Tests\TestCase;

/**
 * Trial -> Grace -> Locked, tiers, paying, blocking and the reminders.
 */
class BillingTest extends TestCase
{
    use BuildsTenant, RefreshDatabase;

    private Teacher $site;

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
        $this->travelTo(CarbonImmutable::parse('2027-01-01 10:00', 'Asia/Colombo'));
        $this->site = $this->makeTeacher('kasun');
        $this->site->forceFill(['status' => TeacherStatus::Trial, 'trial_ends_on' => '2027-01-14'])->save();
    }

    private function billing(): Billing
    {
        return app(Billing::class);
    }

    private function day(string $date): void
    {
        $this->travelTo(CarbonImmutable::parse($date.' 00:30', 'Asia/Colombo'));
        $this->artisan('billing:daily')->assertSuccessful();
        $this->site->refresh();
    }

    private function students(int $count): void
    {
        $offering = $this->makeOffering($this->site);
        foreach (range(1, $count) as $n) {
            $this->enrol($this->makeStudent($this->site, '+9471'.str_pad((string) $n, 7, '0', STR_PAD_LEFT), "S{$n}"), $offering);
        }
    }

    public function test_tiers_follow_the_boundaries_and_yearly_gets_ten_percent_off(): void
    {
        $b = $this->billing();
        $this->assertSame(2900.0, $b->tier(0)['monthly']);
        $this->assertSame(2900.0, $b->tier(99)['monthly']);
        $this->assertSame(4900.0, $b->tier(100)['monthly']);
        $this->assertSame(4900.0, $b->tier(499)['monthly']);
        $this->assertSame(6900.0, $b->tier(500)['monthly']);
        $this->assertSame(9900.0, $b->tier(1000)['monthly']);
        $this->assertSame('100–499 students', $b->tier(250)['label']);

        $this->students(3);
        $this->assertSame(3, $b->activeStudents($this->site));
        $this->assertSame(2900.0, $b->quote($this->site, 'monthly')['amount']);
        $this->assertSame(31320.0, $b->quote($this->site, 'yearly')['amount']); // 2900 x 12 x 0.9

        // The Super Admin changes the prices.
        PlatformSetting::write('pricing', [...PlatformSetting::pricing(), 'tiers' => [['from' => 1, 'price' => 1000], ['from' => 2, 'price' => 2000]], 'yearly_discount' => 20]);
        $this->assertSame(2000.0, $b->quote($this->site, 'monthly')['amount']);
        $this->assertSame(19200.0, $b->quote($this->site, 'yearly')['amount']);
    }

    public function test_trial_then_grace_then_locked_with_reminders(): void
    {
        $this->day('2027-01-07'); // 7 days left
        Notification::assertSentTo($this->site->owner()->first(), BillingNotice::class, fn ($n) => $n->kind === 'trial-7');
        $this->assertSame(TeacherStatus::Trial, $this->site->status);

        $this->day('2027-01-14'); // last trial day: still open
        $this->assertSame(TeacherStatus::Trial, $this->site->status);

        $this->day('2027-01-15');
        $this->assertSame(TeacherStatus::Grace, $this->site->status);
        $this->assertSame('2027-01-21', $this->site->grace_ends_on->toDateString());
        $invoice = $this->site->invoices()->firstOrFail();
        $this->assertSame('unpaid', $invoice->status);
        $this->assertSame('2027-01-15', $invoice->period_from->toDateString());
        $this->get($this->tenantUrl('kasun', 'login'))->assertOk(); // grace: still works

        $this->day('2027-01-22');
        $this->assertSame(TeacherStatus::Locked, $this->site->status);
        $this->get($this->tenantUrl('kasun', 'login'))->assertForbidden(); // students: not available
        $this->assertSame(1, Invoice::query()->count()); // one bill, not one a night
    }

    public function test_paying_opens_the_site_until_the_end_of_the_period(): void
    {
        $this->day('2027-01-15');
        $this->day('2027-01-22'); // locked

        $this->billing()->markPaid($this->site, 'monthly', 2900, 'BOC 123', null);
        $this->site->refresh();
        $this->assertSame(TeacherStatus::Active, $this->site->status);
        $this->assertSame('2027-02-14', $this->site->paid_until->toDateString()); // from 15 Jan, a month
        $this->assertSame('paid', $this->site->invoices()->first()->status);

        $this->day('2027-02-14');
        $this->assertSame(TeacherStatus::Active, $this->site->status);
        $this->day('2027-02-15');
        $this->assertSame(TeacherStatus::Grace, $this->site->status);
        $this->assertSame('2027-02-15', $this->site->invoices()->where('status', 'unpaid')->first()->period_from->toDateString());

        // Yearly next time.
        $this->billing()->markPaid($this->site->fresh(), 'yearly', 31320, null, null);
        $this->assertSame('2028-02-14', $this->site->fresh()->paid_until->toDateString());
    }

    public function test_a_block_stays_until_unblocked_and_extending_the_trial_reopens(): void
    {
        $this->billing()->block($this->site, 'Did not pay for March');
        $this->day('2027-01-02');
        $this->assertTrue($this->site->isBlocked());
        $this->billing()->markPaid($this->site, 'monthly', 2900, null, null);
        $this->assertTrue($this->site->fresh()->isBlocked()); // paying does not undo a block

        $this->billing()->unblock($this->site->fresh());
        $this->assertSame(TeacherStatus::Active, $this->site->fresh()->status);

        $other = $this->makeTeacher('nimal');
        $other->forceFill(['status' => TeacherStatus::Locked, 'trial_ends_on' => '2026-12-01', 'locked_at' => now()])->save();
        $this->billing()->extendTrial($other, '2027-01-20');
        $this->assertSame(TeacherStatus::Trial, $other->fresh()->status);
    }

    private function publishTerms(): void
    {
        PlatformSetting::write('terms', ['version' => 1, 'text' => 'Be good.', 'published_at' => now()->toIso8601String()]);
    }

    public function test_the_owner_must_agree_to_the_terms_and_again_after_a_new_version(): void
    {
        $owner = $this->site->owner()->first();
        $this->actingAs($owner)->get($this->tenantUrl('kasun', 'manage'))->assertOk(); // no terms published yet

        $this->publishTerms();
        $this->actingAs($owner)->get($this->tenantUrl('kasun', 'manage'))->assertRedirect($this->tenantUrl('kasun', 'manage/terms'));
        $this->actingAs($owner)->get($this->tenantUrl('kasun', 'manage/terms'))->assertOk()->assertSee('Be good.')->assertSee('LKR 2,900');
        $this->actingAs($owner)->post($this->tenantUrl('kasun', 'manage/terms'), [])->assertSessionHasErrors('agree');
        $this->actingAs($owner)->post($this->tenantUrl('kasun', 'manage/terms'), ['agree' => '1'])->assertRedirect();

        $this->site->refresh();
        $this->assertSame(1, $this->site->terms_version);
        $this->assertSame($owner->id, $this->site->terms_accepted_by);
        $this->actingAs($owner)->get($this->tenantUrl('kasun', 'manage'))->assertOk();

        // A new version: agree again.
        $admin = $this->makeSuperAdmin();
        $this->actingAs($admin)->put($this->centralUrl('admin/settings/terms'), ['text' => 'Be very good.', 'publish' => '1'])->assertRedirect();
        $this->actingAs($owner)->get($this->tenantUrl('kasun', 'manage'))->assertRedirect($this->tenantUrl('kasun', 'manage/terms'));
    }

    public function test_a_locked_site_shows_staff_only_the_lock_page_and_the_owner_billing(): void
    {
        $this->billing()->block($this->site, 'March not paid');
        $owner = $this->site->owner()->first();

        $this->actingAs($owner)->get($this->tenantUrl('kasun', 'manage/classes'))->assertForbidden()->assertSee('March not paid');
        $this->actingAs($owner)->get($this->tenantUrl('kasun', 'manage/settings/billing'))->assertOk()->assertSee('Blocked');
    }

    public function test_the_owner_sees_the_bill_and_picks_yearly(): void
    {
        PlatformSetting::write('pricing', [...PlatformSetting::pricing(), 'bank_details' => 'BOC 0001234']);
        $this->day('2027-01-15');
        $owner = $this->site->owner()->first();

        $this->actingAs($owner)->get($this->tenantUrl('kasun', 'manage/settings/billing'))->assertOk()
            ->assertSee('To pay')->assertSee('BOC 0001234')->assertSee('LKR 2,900')->assertSee('LKR 31,320');
        $this->actingAs($owner)->get($this->tenantUrl('kasun', 'manage'))->assertSee('Your site locks in');

        $this->actingAs($owner)->put($this->tenantUrl('kasun', 'manage/settings/billing/cycle'), ['billing_cycle' => 'yearly'])->assertRedirect();
        $open = $this->site->invoices()->where('status', 'unpaid')->first();
        $this->assertSame('yearly', $open->cycle);
        $this->assertSame('31320.00', (string) $open->amount);
        $this->assertSame('2028-01-14', $open->period_to->toDateString());
    }

    public function test_the_super_admin_manages_a_site_and_the_prices(): void
    {
        $admin = $this->makeSuperAdmin();
        $url = fn (string $p) => $this->centralUrl("admin/teachers/{$this->site->id}{$p}");

        $this->actingAs($admin)->get($url(''))->assertOk()->assertSee('Mark as paid')->assertSee('Not agreed yet');
        $this->actingAs($admin)->put($url('/trial'), ['until' => '2027-02-01'])->assertRedirect();
        $this->assertSame('2027-02-01', $this->site->fresh()->trial_ends_on->toDateString());

        $this->actingAs($admin)->put($url('/plan'), ['billing_cycle' => 'monthly', 'price_override' => '1500', 'discount_percent' => '50'])->assertRedirect();
        $this->assertSame(750.0, $this->billing()->quote($this->site->fresh())['amount']);

        $this->actingAs($admin)->post($url('/paid'), ['cycle' => 'monthly', 'amount' => '750', 'ref' => 'SLIP-9'])->assertRedirect();
        $this->assertSame(TeacherStatus::Active, $this->site->fresh()->status);
        $this->actingAs($admin)->get($url(''))->assertSee('SLIP-9')->assertSee('paid');

        $this->actingAs($admin)->put($url('/block'), ['reason' => 'Abuse'])->assertRedirect();
        $this->assertTrue($this->site->fresh()->isBlocked());
        $this->actingAs($admin)->put($url('/unblock'))->assertRedirect();
        $this->assertSame(TeacherStatus::Active, $this->site->fresh()->status);

        $this->actingAs($admin)->put($this->centralUrl('admin/settings/pricing'), [
            'tiers' => [['from' => 1, 'price' => 3000], ['from' => 200, 'price' => 5000]], 'yearly_discount' => 15, 'trial_days' => 21, 'grace_days' => 5, 'bank_details' => 'HNB',
        ])->assertSessionHasNoErrors();
        $this->assertSame(21, PlatformSetting::pricing()['trial_days']);
        $this->get($this->centralUrl('terms'))->assertOk()->assertSee('LKR 3,000')->assertSee('199');

        // Only the Super Admin.
        $this->actingAs($this->site->owner()->first())->get($this->centralUrl('admin/settings'))->assertForbidden();
    }

    public function test_a_new_owner_agrees_when_setting_the_password(): void
    {
        $this->publishTerms();
        $owner = $this->site->owner()->first();
        $link = app(PasswordLinks::class)->invite($owner);

        $this->get($link)->assertOk()->assertSee('I agree to the');
        $this->post($link, ['password' => 'new-password-1', 'password_confirmation' => 'new-password-1'])->assertSessionHasErrors('agree');
        $this->assertNull($this->site->fresh()->terms_accepted_at);

        $this->post($link, ['password' => 'new-password-1', 'password_confirmation' => 'new-password-1', 'agree' => '1'])->assertRedirect();
        $this->assertSame(1, $this->site->fresh()->terms_version);
    }
}
