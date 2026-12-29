<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Enums\SiteKind;
use App\Models\IncomeType;
use App\Models\Offering;
use App\Models\Receipt;
use App\Models\Teacher;
use App\Models\TeacherPayout;
use App\Models\User;
use App\Services\Payments\Payments;
use App\Tenancy\CurrentTeacher;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\BuildsTenant;
use Tests\TestCase;

/**
 * The institute's Nexora reads one month of online money: the same
 * numbers as the money report, receipts with names, and nothing private.
 */
class NexoraMonthApiTest extends TestCase
{
    use BuildsTenant, RefreshDatabase;

    private const KEY = 'a-long-nexora-lms-key-0123456789';

    private Teacher $site;

    private User $owner;

    private User $ruwan;

    private Offering $chemistry;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(CarbonImmutable::parse('2027-02-10 10:00', 'Asia/Colombo'));

        $this->site = $this->makeTeacher('apex');
        $this->site->forceFill(['kind' => SiteKind::Institute, 'nexora_url' => 'http://nexora.test', 'nexora_key' => self::KEY])->save();
        $this->owner = $this->ownerOf($this->site);
        $this->ruwan = User::create([
            'teacher_id' => $this->site->id, 'role' => Role::Instructor, 'name' => 'Ruwan', 'phone' => '+94771110001', 'email' => 'ruwan@example.com',
            'password' => 'password', 'status' => 'active', 'permissions' => ['lessons' => true], 'nexora_teacher_id' => 42,
        ]);
        $this->chemistry = $this->makeOffering($this->site, ['title' => 'Chemistry', 'fee' => 2500, 'instructor_id' => $this->ruwan->id]);
        $this->chemistry->forceFill(['teacher_share' => 60])->save();

        // Two students pay Chemistry for February (5,000), and an ID card (500).
        foreach ([['+94712223333', 'Amaya'], ['+94714445555', 'Nethmi']] as [$phone, $name]) {
            $u = $this->makeStudent($this->site, $phone, $name);
            $e = $this->enrol($u, $this->chemistry);
            $sid = $this->in(fn () => $u->student()->first()->id);
            $this->actingAs($this->owner)->post($this->url("manage/students/{$sid}/take-payment"), ['lines' => [$e->id => ['2027-02']], 'method' => 'cash']);
        }
        $card = $this->in(fn () => IncomeType::create(['name' => 'ID card']));
        $this->actingAs($this->owner)->post($this->url('manage/income'), ['income_type_id' => $card->id, 'payer_name' => 'A parent', 'amount' => 500, 'method' => 'cash']);
        auth()->logout();
    }

    private function in(callable $fn): mixed
    {
        return app(CurrentTeacher::class)->runAs($this->site, $fn);
    }

    private function url(string $path): string
    {
        return $this->tenantUrl('apex', $path);
    }

    private function month(?string $key = self::KEY, string $month = '2027-02')
    {
        return $this->getJson($this->url('api/nexora/month?month='.$month), $key === null ? [] : ['X-Lms-Key' => $key]);
    }

    public function test_it_gives_the_months_money_like_the_report(): void
    {
        $r = $this->month()->assertOk();

        $r->assertJsonPath('month', '2027-02')
            ->assertJsonPath('total_income', 5500)
            ->assertJsonPath('income.class_fees', 5000)
            ->assertJsonPath('income.other', 500)
            ->assertJsonPath('teacher_shares', 3000)
            ->assertJsonPath('institute_income', 2500)
            ->assertJsonPath('profit', 2500)
            ->assertJsonPath('teachers.0.name', 'Ruwan')
            ->assertJsonPath('teachers.0.nexora_teacher_id', 42)
            ->assertJsonPath('teachers.0.share', 3000)
            ->assertJsonPath('teachers.0.paid', false)
            ->assertJsonPath('classes.0.title', 'Chemistry')
            ->assertJsonCount(3, 'receipts')
            ->assertJsonPath('receipts.0.student', 'Amaya')
            ->assertJsonPath('receipts.0.receipt_no', 'REC-00001')
            ->assertJsonPath('receipts.2.student', 'A parent');

        // Same numbers as the owner's money report.
        $this->actingAs($this->owner)->get($this->url('manage/reports?month=2027-02'))->assertOk()->assertSee('3,000');
    }

    public function test_nothing_private_leaves(): void
    {
        $body = $this->month()->assertOk()->getContent();

        foreach (['+9471', '0712223333', 'ruwan@example.com', 'phone', 'email', 'address', 'guardian', 'nic', self::KEY] as $secret) {
            $this->assertStringNotContainsString($secret, $body, "Leaked: {$secret}");
        }
    }

    public function test_a_void_receipt_and_a_paid_teacher(): void
    {
        $first = $this->in(fn () => Receipt::query()->orderBy('number')->first());
        $this->in(fn () => app(Payments::class)->void($first, 'Wrong student', $this->owner));
        $this->in(fn () => TeacherPayout::create(['instructor_id' => $this->ruwan->id, 'month' => '2027-02', 'amount' => 1500, 'paid_at' => now(), 'paid_by' => $this->owner->id]));

        $this->month()->assertOk()
            ->assertJsonPath('total_income', 3000)
            ->assertJsonPath('teacher_shares', 1500)
            ->assertJsonCount(2, 'receipts')
            ->assertJsonPath('teachers.0.paid', true)
            ->assertJsonPath('teachers.0.paid_on', '2027-02-10');

        $this->month(month: '2027-01')->assertOk()->assertJsonPath('total_income', 0)->assertJsonCount(0, 'receipts');
    }

    public function test_wrong_key_no_key_or_not_connected_is_not_found(): void
    {
        $this->month('wrong-key-wrong-key-wrong-key')->assertNotFound();
        $this->month(null)->assertNotFound();
        $this->month('')->assertNotFound();

        // Another site never answers with this key.
        $this->makeTeacher('solo');
        $this->getJson($this->tenantUrl('solo', 'api/nexora/month'), ['X-Lms-Key' => self::KEY])->assertNotFound();

        // Disconnected.
        $this->site->forceFill(['nexora_key' => null])->save();
        $this->month()->assertNotFound();
    }

    public function test_a_bad_month_falls_back_to_this_month(): void
    {
        $this->month(month: 'drop-table')->assertOk()->assertJsonPath('month', '2027-02');
    }
}
