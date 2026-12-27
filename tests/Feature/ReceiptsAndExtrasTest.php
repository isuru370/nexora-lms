<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Enums\SiteKind;
use App\Models\Enrolment;
use App\Models\IncomeType;
use App\Models\Offering;
use App\Models\OfferingItem;
use App\Models\Payment;
use App\Models\PaymentPeriod;
use App\Models\Receipt;
use App\Models\Student;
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
 * Receipts REC-00001…, void, the admission fee, class extras (seminar,
 * tute) online and at the office, and other income.
 */
class ReceiptsAndExtrasTest extends TestCase
{
    use BuildsTenant, RefreshDatabase;

    private Teacher $site;

    private User $owner;

    private User $ruwan;

    private User $amaya;

    private Offering $chemistry;

    private Enrolment $enrolment;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->travelTo(CarbonImmutable::parse('2027-01-05 10:00', 'Asia/Colombo'));

        $this->site = $this->makeTeacher('apex');
        $this->site->forceFill(['kind' => SiteKind::Institute, 'bank_accounts' => [['bank' => 'BOC', 'branch' => '', 'name' => 'Apex', 'number' => '1']]])->save();
        $this->owner = $this->ownerOf($this->site);
        $this->ruwan = User::create([
            'teacher_id' => $this->site->id, 'role' => Role::Instructor, 'name' => 'Ruwan', 'phone' => '+94771110001',
            'password' => 'password', 'status' => 'active', 'permissions' => ['lessons' => true, 'students' => true, 'payments' => true],
        ]);
        $this->chemistry = $this->makeOffering($this->site, ['title' => 'Chemistry', 'fee' => 2500, 'instructor_id' => $this->ruwan->id]);
        $this->amaya = $this->makeStudent($this->site, '+94712223333', 'Amaya');
        $this->enrolment = $this->enrol($this->amaya, $this->chemistry);
        $this->travelTo(CarbonImmutable::parse('2027-02-10 10:00', 'Asia/Colombo'));
    }

    private function in(callable $fn): mixed
    {
        return app(CurrentTeacher::class)->runAs($this->site, $fn);
    }

    private function url(string $path): string
    {
        return $this->tenantUrl('apex', $path);
    }

    private function sid(User $u): int
    {
        return $this->in(fn () => $u->student()->first()->id);
    }

    private function slip(User $u, array $data)
    {
        return $this->actingAs($u)->post($this->url('pay'), $data + ['slip' => UploadedFile::fake()->image('slip.jpg', 600, 900)]);
    }

    private function lastPayment(): Payment
    {
        return $this->in(fn () => Payment::query()->with(['lines', 'receipt'])->latest('id')->firstOrFail());
    }

    private function item(array $attrs = []): OfferingItem
    {
        return $this->in(fn () => $this->chemistry->items()->create($attrs + ['name' => 'January seminar', 'amount' => 1000, 'online' => true]));
    }

    public function test_every_kind_of_payment_gets_the_next_receipt_number(): void
    {
        $this->slip($this->amaya, ['lines' => [$this->enrolment->id => ['2027-02']]])->assertSessionHasNoErrors();
        $this->actingAs($this->owner)->put($this->url("manage/payments/{$this->lastPayment()->id}/approve"));
        $this->assertSame('REC-00001', $this->lastPayment()->receipt_no);

        $this->actingAs($this->owner)->post($this->url("manage/students/{$this->sid($this->amaya)}/take-payment"), ['lines' => [$this->enrolment->id => ['2027-03']], 'method' => 'cash'])
            ->assertRedirect();
        $this->assertSame('REC-00002', $this->lastPayment()->receipt_no);

        $card = $this->in(fn () => IncomeType::create(['name' => 'ID card', 'default_amount' => 200]));
        $this->actingAs($this->owner)->post($this->url('manage/income'), ['income_type_id' => $card->id, 'payer_name' => 'A parent', 'amount' => 200, 'method' => 'cash'])
            ->assertRedirect();
        $p = $this->lastPayment();
        $this->assertSame(['REC-00003', null, 'A parent'], [$p->receipt_no, $p->student_id, $p->payerName()]);

        $this->assertSame([1, 2, 3], $this->in(fn () => Receipt::query()->orderBy('number')->pluck('number')->all()));
        $this->actingAs($this->owner)->get($this->url('manage/receipts?from=2027-02-01&to=2027-02-28'))->assertOk()
            ->assertSee('REC-00003')->assertSee('LKR 5,200')->assertSee('A parent');
        $this->actingAs($this->owner)->get($this->url('manage/receipts?from=2027-02-01&to=2027-02-28&kind=income'))
            ->assertSee('REC-00003')->assertDontSee('REC-00001');
        $this->actingAs($this->owner)->get($this->url("manage/payments/{$p->id}/receipt"))->assertOk()->assertSee('ID card')->assertSee('A parent');
        $this->assertStringContainsString('receipts-2027-02-01-2027-02-28.xlsx',
            $this->actingAs($this->owner)->get($this->url('manage/receipts/excel?from=2027-02-01&to=2027-02-28'))->headers->get('content-disposition'));

        // Teachers never reach receipts or other income.
        $this->actingAs($this->ruwan)->get($this->url('manage/receipts'))->assertForbidden();
        $this->actingAs($this->ruwan)->get($this->url('manage/income/create'))->assertForbidden();
    }

    public function test_voiding_keeps_the_receipt_and_opens_the_month_again(): void
    {
        $this->actingAs($this->owner)->post($this->url("manage/students/{$this->sid($this->amaya)}/take-payment"), ['lines' => [$this->enrolment->id => ['2027-02']], 'method' => 'cash']);
        $p = $this->lastPayment();
        $this->assertTrue($this->in(fn () => PaymentPeriod::query()->where('month', '2027-02')->exists()));

        $this->actingAs($this->owner)->put($this->url("manage/receipts/{$p->receipt->id}/void"), ['reason' => 'Wrong student'])->assertRedirect();
        $p = $this->lastPayment();
        $this->assertSame('void', $p->status);
        $this->assertNotNull($p->receipt->voided_at);
        $this->assertFalse($this->in(fn () => PaymentPeriod::query()->where('month', '2027-02')->exists()));
        $this->actingAs($this->owner)->get($this->url("manage/payments/{$p->id}/receipt"))->assertSee('VOID');
        $this->actingAs($this->owner)->put($this->url("manage/receipts/{$p->receipt->id}/void"), ['reason' => 'again'])->assertSessionHasErrors('receipt');

        // The month can be paid again, and the number is not reused.
        $this->actingAs($this->owner)->post($this->url("manage/students/{$this->sid($this->amaya)}/take-payment"), ['lines' => [$this->enrolment->id => ['2027-02']], 'method' => 'cash']);
        $this->assertSame('REC-00002', $this->lastPayment()->receipt_no);
        $this->actingAs($this->owner)->get($this->url('manage/receipts?from=2027-02-01&to=2027-02-28'))->assertSee('LKR 2,500')->assertSee('VOID');
    }

    public function test_admission_is_asked_from_new_students_and_paid_once(): void
    {
        $this->actingAs($this->owner)->put($this->url('manage/settings/payments'), ['admission_on' => '1', 'admission_fee' => '1000'])->assertSessionHasNoErrors();
        $this->assertTrue($this->site->fresh()->asksAdmission());
        $this->assertNull($this->in(fn () => $this->amaya->student()->first()->admission)); // older students are not asked

        auth()->logout();
        $this->get($this->url('register'))->assertSee('Admission fee: LKR 1,000');
        $this->site->refresh();
        $nethmi = $this->makeStudent($this->site, '+94714445555', 'Nethmi');
        $this->assertSame(Student::ADMISSION_DUE, $this->in(fn () => $nethmi->student()->first()->admission));
        $in = $this->enrol($nethmi, $this->chemistry);

        $this->actingAs($nethmi)->get($this->url('dashboard'))->assertSee('Admission fee · LKR 1,000');
        $this->actingAs($nethmi)->get($this->url('pay'))->assertOk()->assertSee('Admission fee');

        // The admission fee is always on the first slip.
        $this->slip($nethmi, ['lines' => [$in->id => ['2027-02']]])->assertSessionHasNoErrors();
        $p = $this->lastPayment();
        $this->assertSame(['admission', 'class_fee'], $p->lines->pluck('kind')->all());
        $this->assertSame('3500.00', (string) $p->amount);
        $this->actingAs($nethmi)->get($this->url('dashboard'))->assertSee('Your slip is being checked.');

        $this->actingAs($this->owner)->put($this->url("manage/payments/{$p->id}/approve"));
        $this->assertSame(Student::ADMISSION_PAID, $this->in(fn () => $nethmi->student()->first()->admission));
        $nethmi->refresh();
        $this->actingAs($nethmi)->get($this->url('dashboard'))->assertDontSee('Admission fee ·');
        $this->actingAs($this->owner)->get($this->url("manage/payments/{$p->id}/receipt"))->assertSee('Admission fee')->assertSee('LKR 3,500');

        // Void: due again.
        $this->actingAs($this->owner)->put($this->url("manage/receipts/{$this->lastPayment()->receipt->id}/void"), ['reason' => 'Bounced']);
        $this->assertSame(Student::ADMISSION_DUE, $this->in(fn () => $nethmi->student()->first()->admission));

        // Waived (with a reason): never asked again.
        $sid = $this->sid($nethmi);
        $this->actingAs($this->owner)->put($this->url("manage/students/{$sid}/admission"), ['action' => 'waive'])->assertSessionHasErrors('reason');
        $this->actingAs($this->owner)->put($this->url("manage/students/{$sid}/admission"), ['action' => 'waive', 'reason' => 'Scholarship'])->assertRedirect();
        $nethmi->refresh();
        $this->actingAs($nethmi)->get($this->url('pay'))->assertDontSee('Admission fee');

        // An older student can be asked; then it is taken at the office.
        $amaya = $this->sid($this->amaya);
        $this->actingAs($this->owner)->put($this->url("manage/students/{$amaya}/admission"), ['action' => 'due']);
        $this->actingAs($this->owner)->get($this->url("manage/students/{$amaya}/take-payment"))->assertSee('Admission fee');
        $this->actingAs($this->owner)->post($this->url("manage/students/{$amaya}/take-payment"), ['admission' => '1', 'method' => 'cash'])->assertRedirect();
        $this->assertSame(['admission'], $this->lastPayment()->lines->pluck('kind')->all());
        $this->assertSame(Student::ADMISSION_PAID, $this->in(fn () => $this->amaya->student()->first()->admission));
    }

    public function test_class_extras_are_paid_once_online_or_at_the_office(): void
    {
        // The class's teacher adds them (he has "payments"), not to another class.
        $this->actingAs($this->ruwan)->post($this->url("manage/classes/{$this->chemistry->id}/items"), ['name' => 'January seminar', 'amount' => '1000', 'online' => '1'])->assertRedirect();
        $this->actingAs($this->ruwan)->post($this->url("manage/classes/{$this->chemistry->id}/items"), ['name' => 'Model paper', 'amount' => '300', 'online' => '0'])->assertRedirect();
        $physics = $this->makeOffering($this->site, ['title' => 'Physics']);
        $this->actingAs($this->ruwan)->post($this->url("manage/classes/{$physics->id}/items"), ['name' => 'x', 'amount' => '1'])->assertNotFound();
        [$seminar, $paper] = $this->in(fn () => OfferingItem::query()->orderBy('id')->get()->all());

        // The student sees only the online one, on the class page and the pay page.
        $this->actingAs($this->amaya)->get($this->url("classes/{$this->chemistry->slug}"))->assertSee('January seminar')->assertDontSee('Model paper');
        $this->actingAs($this->amaya)->get($this->url('pay'))->assertSee('January seminar')->assertDontSee('Model paper');
        $this->slip($this->amaya, ['items' => [$paper->id]])->assertSessionHasErrors('items');

        // Only the seminar, no months.
        $this->slip($this->amaya, ['items' => [$seminar->id]])->assertSessionHasNoErrors();
        $p = $this->lastPayment();
        $this->assertSame(['item', '1000.00'], [$p->lines->first()->kind, (string) $p->amount]);
        $this->slip($this->amaya, ['items' => [$seminar->id]])->assertSessionHasErrors('items'); // waiting
        $this->actingAs($this->amaya)->get($this->url("classes/{$this->chemistry->slug}"))->assertSee('Checking');

        $this->actingAs($this->owner)->put($this->url("manage/payments/{$p->id}/approve"));
        $this->actingAs($this->amaya)->get($this->url("classes/{$this->chemistry->slug}"))->assertSee('Paid');
        $this->actingAs($this->amaya)->get($this->url('pay'))->assertDontSee('January seminar');

        // The office-only paper, at the office.
        $sid = $this->sid($this->amaya);
        $this->actingAs($this->owner)->get($this->url("manage/students/{$sid}/take-payment"))->assertSee('Model paper')->assertDontSee('January seminar');
        $this->actingAs($this->owner)->post($this->url("manage/students/{$sid}/take-payment"), ['items' => [$paper->id], 'method' => 'cash'])->assertRedirect();
        $this->assertSame('REC-00002', $this->lastPayment()->receipt_no);

        // Paid for: its amount stays, and "delete" turns it off.
        $this->actingAs($this->ruwan)->put($this->url("manage/classes/{$this->chemistry->id}/items/{$seminar->id}"), ['name' => 'January seminar', 'amount' => '1200', 'online' => '1'])
            ->assertSessionHasErrors('item');
        $this->actingAs($this->ruwan)->delete($this->url("manage/classes/{$this->chemistry->id}/items/{$seminar->id}"))->assertRedirect();
        $this->assertFalse($this->in(fn () => $seminar->fresh()->is_active));

        // The class list shows who paid the seminar.
        $this->actingAs($this->owner)->get($this->url("manage/classes/{$this->chemistry->id}/students?item={$seminar->id}"))->assertOk()
            ->assertSee('January seminar')->assertSee('REC-00001');
        $this->actingAs($this->owner)->get($this->url("manage/classes/{$this->chemistry->id}/students?item={$seminar->id}&status=unpaid"))->assertDontSee('Amaya');

        // His read-only list shows the extra on his class (when allowed).
        $this->site->forceFill(['teacher_settings' => ['see_payments' => true]])->save();
        $this->actingAs($this->ruwan)->get($this->url('manage/class-payments'))->assertSee('Chemistry · January seminar');
    }

    public function test_receipts_from_before_are_numbered_again_by_the_migration(): void
    {
        // The migration itself is checked on MariaDB; here: the format.
        $this->assertSame('REC-00001', Receipt::format(1));
        $this->assertSame('REC-12345', Receipt::format(12345));
        $this->assertSame('REC-100000', Receipt::format(100000));
    }
}
