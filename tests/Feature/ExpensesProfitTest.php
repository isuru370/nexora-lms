<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Enums\SiteKind;
use App\Models\Enrolment;
use App\Models\Expense;
use App\Models\ExpenseCategory;
use App\Models\IncomeSplit;
use App\Models\IncomeType;
use App\Models\Offering;
use App\Models\Receipt;
use App\Models\Teacher;
use App\Models\TeacherPayout;
use App\Models\User;
use App\Tenancy\CurrentTeacher;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\BuildsTenant;
use Tests\TestCase;

/**
 * Expenses (limited to the month's income less teachers' shares), the
 * teacher share, the money report and who may see it.
 */
class ExpensesProfitTest extends TestCase
{
    use BuildsTenant, RefreshDatabase;

    private Teacher $site;

    private User $owner;

    private User $ruwan;

    private User $kamal;

    private Offering $chemistry;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->travelTo(CarbonImmutable::parse('2027-01-05 10:00', 'Asia/Colombo'));

        $this->site = $this->makeTeacher('apex');
        $this->site->forceFill(['kind' => SiteKind::Institute])->save();
        $this->owner = $this->ownerOf($this->site);
        $this->ruwan = User::create([
            'teacher_id' => $this->site->id, 'role' => Role::Instructor, 'name' => 'Ruwan', 'phone' => '+94771110001',
            'password' => 'password', 'status' => 'active', 'permissions' => ['lessons' => true, 'students' => true, 'payments' => true],
        ]);
        $this->kamal = User::create([
            'teacher_id' => $this->site->id, 'role' => Role::Assistant, 'name' => 'Kamal', 'phone' => '+94771110002',
            'password' => 'password', 'status' => 'active', 'permissions' => ['students' => true, 'payments' => true],
        ]);
        $this->chemistry = $this->makeOffering($this->site, ['title' => 'Chemistry', 'fee' => 2500, 'instructor_id' => $this->ruwan->id]);

        // February: two students pay Chemistry at the office (5,000), and an ID card (500).
        $amaya = $this->makeStudent($this->site, '+94712223333', 'Amaya');
        $nethmi = $this->makeStudent($this->site, '+94714445555', 'Nethmi');
        $a = $this->enrol($amaya, $this->chemistry);
        $n = $this->enrol($nethmi, $this->chemistry);
        $this->travelTo(CarbonImmutable::parse('2027-02-10 10:00', 'Asia/Colombo'));
        foreach ([[$amaya, $a], [$nethmi, $n]] as [$u, $e]) {
            $sid = $this->in(fn () => $u->student()->first()->id);
            $this->actingAs($this->owner)->post($this->url("manage/students/{$sid}/take-payment"), ['lines' => [$e->id => ['2027-02']], 'method' => 'cash']);
        }
        $card = $this->in(fn () => IncomeType::create(['name' => 'ID card']));
        $this->actingAs($this->owner)->post($this->url('manage/income'), ['income_type_id' => $card->id, 'payer_name' => 'A parent', 'amount' => 500, 'method' => 'cash']);
    }

    private function in(callable $fn): mixed
    {
        return app(CurrentTeacher::class)->runAs($this->site, $fn);
    }

    private function url(string $path): string
    {
        return $this->tenantUrl('apex', $path);
    }

    private function category(string $name = 'Ads'): ExpenseCategory
    {
        return $this->in(function () use ($name) {
            ExpenseCategory::ensureDefaults();

            return ExpenseCategory::query()->where('name', $name)->firstOrFail();
        });
    }

    private function spend(float $amount, string $on = '2027-02-10', ?User $by = null)
    {
        return $this->actingAs($by ?? $this->owner)->post($this->url('manage/expenses'), [
            'expense_category_id' => $this->category()->id, 'amount' => $amount, 'spent_on' => $on, 'method' => 'cash',
        ]);
    }

    private function setShares(string $teacher, string $institute)
    {
        return $this->actingAs($this->owner)->put($this->url("manage/classes/{$this->chemistry->id}"), [
            'title' => 'Chemistry', 'subject' => 'Chemistry', 'fee' => '2500', 'old_lessons_access' => 'forever', 'past_lessons_access' => '0',
            'grace_days' => '0', 'is_published' => '1', 'instructor_id' => $this->ruwan->id, 'teacher_share' => $teacher, 'institute_share' => $institute,
        ]);
    }

    private function takeCash(string $phone, string $month = '2027-03'): void
    {
        $student = $this->in(fn () => User::query()->where('phone', $phone)->firstOrFail()->student()->firstOrFail());
        $e = $this->in(fn () => Enrolment::query()->where('student_id', $student->id)->firstOrFail());
        $this->actingAs($this->owner)->post($this->url("manage/students/{$student->id}/take-payment"), ['lines' => [$e->id => [$month]], 'method' => 'cash'])
            ->assertSessionHasNoErrors();
    }

    public function test_the_two_shares_must_add_up_to_100(): void
    {
        $this->setShares('70', '20')->assertSessionHasErrors(['teacher_share' => 'The teacher share and the institute share must add up to 100%.']);
        $this->setShares('70', '')->assertSessionHasErrors('institute_share');
        $this->setShares('70', '30')->assertSessionHasNoErrors();
        $this->assertSame('70.00', (string) $this->chemistry->fresh()->teacher_share);
        $this->actingAs($this->owner)->get($this->url("manage/classes/{$this->chemistry->id}/edit"))->assertSee('Institute share');
    }

    public function test_each_payment_is_split_with_the_percent_of_that_moment(): void
    {
        // February was paid before any share: all to the institute.
        $feb = $this->actingAs($this->owner)->get($this->url('manage/reports?month=2027-02'))->viewData('p');
        $this->assertSame([5500.0, 0.0, 5500.0], [$feb['total_income'], $feb['shares'], $feb['institute_income']]);

        // March: 70 / 30, Amaya pays; then 60 / 40, Nethmi pays.
        $this->travelTo(CarbonImmutable::parse('2027-03-03 10:00', 'Asia/Colombo'));
        $this->setShares('70', '30')->assertSessionHasNoErrors();
        $this->takeCash('+94712223333');
        $this->setShares('60', '40')->assertSessionHasNoErrors();
        $this->takeCash('+94714445555');

        $splits = $this->in(fn () => IncomeSplit::query()->where('month', '2027-03')->orderBy('id')->get());
        $this->assertSame([['70.00', '1750.00', '750.00'], ['60.00', '1500.00', '1000.00']],
            $splits->map(fn ($x) => [(string) $x->teacher_pct, (string) $x->teacher_amount, (string) $x->institute_amount])->all());

        $this->spend(500, '2027-03-03')->assertSessionHasNoErrors();
        $res = $this->actingAs($this->owner)->get($this->url('manage/reports?month=2027-03'))->assertOk();
        $p = $res->viewData('p');
        $this->assertSame([5000.0, 3250.0, 1750.0, 500.0, 1250.0], [$p['total_income'], $p['shares'], $p['institute_income'], $p['total_expenses'], $p['profit']]);
        $res->assertSee('Ruwan')->assertSee('LKR 3,250')->assertSee('60% / 70%')->assertSee('Mark paid');

        // Only the institute income can be spent.
        $this->spend(1300, '2027-03-03')->assertSessionHasErrors('amount');

        // A voided receipt takes its split out.
        $receipt = $this->in(fn () => Receipt::query()->latest('number')->first());
        $this->actingAs($this->owner)->put($this->url("manage/receipts/{$receipt->id}/void"), ['reason' => 'Mistake']);
        $this->assertSame(1750.0, $this->actingAs($this->owner)->get($this->url('manage/reports?month=2027-03'))->viewData('p')['shares']);

        // Mark Ruwan paid for March, then undo.
        $this->actingAs($this->owner)->post($this->url("manage/reports/payouts/{$this->ruwan->id}"), ['month' => '2027-03'])->assertRedirect();
        $this->assertSame('1750.00', (string) $this->in(fn () => TeacherPayout::query()->first()->amount));
        $this->actingAs($this->owner)->get($this->url('manage/reports?month=2027-03'))->assertSee('Paid 3 Mar');
        $this->actingAs($this->owner)->delete($this->url("manage/reports/payouts/{$this->ruwan->id}"), ['month' => '2027-03']);
        $this->assertSame(0, $this->in(fn () => TeacherPayout::query()->count()));
        $this->actingAs($this->owner)->post($this->url("manage/reports/payouts/{$this->kamal->id}"), ['month' => '2027-03'])->assertNotFound();

        $this->assertStringContainsString('money-report-2027-03.xlsx', $this->actingAs($this->owner)->get($this->url('manage/reports/excel?month=2027-03'))->headers->get('content-disposition'));
        $this->actingAs($this->owner)->get($this->url('manage/reports/print?month=2027-03'))->assertOk()->assertSee('Institute income');
    }

    public function test_a_teacher_sees_only_their_own_earnings_when_allowed(): void
    {
        $this->travelTo(CarbonImmutable::parse('2027-03-03 10:00', 'Asia/Colombo'));
        $this->setShares('70', '30');
        $this->takeCash('+94712223333');

        $this->actingAs($this->ruwan)->get($this->url('manage/earnings'))->assertForbidden();
        $this->site->forceFill(['teacher_settings' => ['see_earnings' => true]])->save();
        $this->actingAs($this->ruwan)->get($this->url('manage'))->assertSee('My earnings');
        $this->actingAs($this->ruwan)->get($this->url('manage/earnings?month=2027-03'))->assertOk()
            ->assertSee('LKR 1,750')->assertSee('Chemistry')->assertSee('Not yet')
            ->assertDontSee('LKR 750')->assertDontSee('Institute income')->assertDontSee('Amaya');

        $this->actingAs($this->owner)->post($this->url("manage/reports/payouts/{$this->ruwan->id}"), ['month' => '2027-03']);
        $this->actingAs($this->ruwan)->get($this->url('manage/earnings?month=2027-03'))->assertSee('Paid to you')->assertDontSee('Not yet');
    }

    public function test_a_months_expenses_cannot_be_more_than_what_is_left(): void
    {
        // February: 5,500 in, no shares yet.
        $this->spend(5000)->assertSessionHasNoErrors();
        $this->spend(600)->assertSessionHasErrors(['amount' => 'Only LKR 500 is left to spend in February 2027 (its institute income less other expenses).']);
        $this->spend(500)->assertSessionHasNoErrors();

        // March has no income yet: nothing can be spent in it.
        $this->travelTo(CarbonImmutable::parse('2027-03-02 10:00', 'Asia/Colombo'));
        $this->spend(100, '2027-03-02')->assertSessionHasErrors('amount');

        // A voided expense frees its money; the page shows what is left.
        $first = $this->in(fn () => Expense::query()->orderBy('id')->first());
        $this->actingAs($this->owner)->put($this->url("manage/expenses/{$first->id}/void"), ['reason' => 'Typed twice'])->assertRedirect();
        $this->actingAs($this->owner)->get($this->url('manage/expenses?month=2027-02'))->assertSee('Left to spend in February: LKR 5,000')->assertSee('VOID');
        $this->spend(5000, '2027-02-08')->assertSessionHasNoErrors();

        // A future date is not allowed.
        $this->spend(1, '2027-04-01')->assertSessionHasErrors('spent_on');
    }

    public function test_a_bill_is_private_and_kept_with_the_expense(): void
    {
        $this->actingAs($this->owner)->post($this->url('manage/expenses'), [
            'expense_category_id' => $this->category('Rent')->id, 'amount' => 300, 'spent_on' => '2027-02-09', 'method' => 'bank',
            'bill' => UploadedFile::fake()->image('bill.jpg', 600, 800),
        ])->assertSessionHasNoErrors();
        $e = $this->in(fn () => Expense::query()->firstOrFail());
        Storage::disk('local')->assertExists($e->bill_path);
        $this->actingAs($this->owner)->get($this->url("manage/expenses/{$e->id}/bill"))->assertOk();
        $this->actingAs($this->ruwan)->get($this->url("manage/expenses/{$e->id}/bill"))->assertForbidden();
    }

    public function test_only_the_owner_and_assistants_with_reports_see_money(): void
    {
        $this->actingAs($this->ruwan)->get($this->url('manage/reports'))->assertForbidden();
        $this->actingAs($this->ruwan)->get($this->url('manage/expenses'))->assertForbidden();
        $this->actingAs($this->kamal)->get($this->url('manage/reports'))->assertForbidden();
        $this->actingAs($this->kamal)->get($this->url('manage'))->assertDontSee('manage/reports', false);

        $this->kamal->update(['permissions' => ['students' => true, 'payments' => true, 'reports' => true]]);
        $this->actingAs($this->kamal)->get($this->url('manage/reports?month=2027-02'))->assertOk();
        $this->spend(100, '2027-02-10', $this->kamal)->assertSessionHasNoErrors();

        // A teacher cannot set his own share.
        $this->actingAs($this->ruwan)->put($this->url("manage/classes/{$this->chemistry->id}"), [
            'title' => 'Chemistry', 'subject' => 'Chemistry', 'fee' => '2500', 'old_lessons_access' => 'forever', 'past_lessons_access' => '0',
            'grace_days' => '0', 'is_published' => '1', 'teacher_share' => '99',
        ]);
        $this->assertNull($this->chemistry->fresh()->teacher_share);
    }
}
