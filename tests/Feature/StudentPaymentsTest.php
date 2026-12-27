<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Enums\SiteKind;
use App\Models\Enrolment;
use App\Models\Offering;
use App\Models\OfferingFee;
use App\Models\Payment;
use App\Models\PaymentPeriod;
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
 * Class fees: the student sends a slip, staff approve or reject, cash,
 * fee options by the "payments" permission, and slips stay private.
 */
class StudentPaymentsTest extends TestCase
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
        Storage::fake('public');
        $this->travelTo(CarbonImmutable::parse('2027-02-10 10:00', 'Asia/Colombo'));

        $this->site = $this->makeTeacher('apex');
        $this->site->forceFill(['kind' => SiteKind::Institute, 'bank_accounts' => [['bank' => 'BOC', 'branch' => 'Kandy', 'name' => 'Apex', 'number' => '0001234567']]])->save();
        $this->owner = $this->ownerOf($this->site);
        $this->ruwan = User::create([
            'teacher_id' => $this->site->id, 'role' => Role::Instructor, 'name' => 'Ruwan', 'phone' => '+94771110001',
            'email' => 'ruwan@example.com', 'password' => 'password', 'status' => 'active', 'permissions' => ['lessons' => true, 'students' => true],
        ]);
        $this->chemistry = $this->makeOffering($this->site, ['title' => 'Chemistry', 'fee' => 2800, 'instructor_id' => $this->ruwan->id]);
        $this->amaya = $this->makeStudent($this->site, '+94712223333', 'Amaya');
        $this->travelTo(CarbonImmutable::parse('2027-01-05 10:00', 'Asia/Colombo'));
        $this->enrolment = $this->enrol($this->amaya, $this->chemistry);
        $this->travelTo(CarbonImmutable::parse('2027-02-10 10:00', 'Asia/Colombo'));
    }

    private function url(string $path): string
    {
        return $this->tenantUrl('apex', $path);
    }

    private function in(callable $fn): mixed
    {
        return app(CurrentTeacher::class)->runAs($this->site, $fn);
    }

    private function sendSlip(array $months = ['2027-02'])
    {
        return $this->actingAs($this->amaya)->post($this->url("classes/{$this->chemistry->slug}/pay"), [
            'months' => $months, 'slip' => UploadedFile::fake()->image('slip.jpg', 800, 1200), 'bank_ref' => 'TX-1',
        ]);
    }

    private function payment(): Payment
    {
        return $this->in(fn () => Payment::query()->latest('id')->firstOrFail());
    }

    public function test_the_student_sees_months_and_sends_a_slip_that_waits(): void
    {
        $this->actingAs($this->amaya)->get($this->url("classes/{$this->chemistry->slug}"))->assertOk()
            ->assertSee('Payments')->assertSee('February 2027')->assertSee('Not paid')->assertSee('Pay and send the slip');
        $this->actingAs($this->amaya)->get($this->url("classes/{$this->chemistry->slug}/pay"))->assertOk()
            ->assertSee('0001234567')->assertSee('January 2027')->assertSee('April 2027')->assertDontSee('May 2027');

        $this->sendSlip(['2027-02', '2027-03'])->assertSessionHasNoErrors();
        $p = $this->payment();
        $this->assertSame('pending', $p->status);
        $this->assertSame('5600.00', (string) $p->amount); // 2 x 2800
        Storage::disk('local')->assertExists($p->slip_path);

        // Waiting does not open the class, and the same months cannot be sent twice.
        $this->assertFalse($this->in(fn () => PaymentPeriod::query()->exists()));
        $this->sendSlip(['2027-02'])->assertSessionHasErrors('months');
        $this->sendSlip(['2027-01', '2027-04', '2027-02', '2027-03'])->assertSessionHasErrors('months'); // more than 3
        $this->actingAs($this->amaya)->get($this->url("classes/{$this->chemistry->slug}"))->assertSee('Checking');
    }

    public function test_approving_marks_the_months_paid_and_makes_a_receipt(): void
    {
        $this->sendSlip(['2027-02', '2027-03']);
        $p = $this->payment();

        $this->actingAs($this->owner)->get($this->url('manage/payments'))->assertOk()->assertSee('Amaya');
        $this->actingAs($this->owner)->get($this->url("manage/payments/{$p->id}"))->assertOk()->assertSee('Approve');
        $this->actingAs($this->owner)->get($this->url("manage/payments/{$p->id}/slip"))->assertOk();
        $this->actingAs($this->owner)->put($this->url("manage/payments/{$p->id}/approve"))->assertRedirect();

        $p->refresh();
        $this->assertSame('approved', $p->status);
        $this->assertSame('R-000001', $p->receipt_no);
        $this->assertSame(['2027-02', '2027-03'], $this->in(fn () => PaymentPeriod::query()->orderBy('month')->pluck('month')->all()));

        $this->actingAs($this->amaya)->get($this->url("payments/{$p->id}/receipt"))->assertOk()->assertSee('R-000001')->assertSee('LKR 5,600');
        $this->actingAs($this->owner)->put($this->url("manage/payments/{$p->id}/approve"))->assertSessionHasErrors('payment'); // once
    }

    public function test_a_rejected_slip_shows_why_and_can_be_sent_again(): void
    {
        $this->sendSlip();
        $p = $this->payment();
        $this->actingAs($this->owner)->put($this->url("manage/payments/{$p->id}/reject"), ['reason' => 'The amount is not right.'])->assertRedirect();

        $this->assertSame('rejected', $p->fresh()->status);
        $this->actingAs($this->amaya)->get($this->url("classes/{$this->chemistry->slug}"))->assertSee('The amount is not right.');
        $this->sendSlip()->assertSessionHasNoErrors(); // the month is open to pay again
    }

    public function test_slips_and_receipts_are_private(): void
    {
        $this->sendSlip();
        $p = $this->payment();
        $other = $this->makeStudent($this->site, '+94719998888', 'Other');

        $this->actingAs($other)->get($this->url("payments/{$p->id}/slip"))->assertNotFound();
        $this->actingAs($this->amaya)->get($this->url("payments/{$p->id}/slip"))->assertOk();

        // A teacher without "payments" cannot see payments at all.
        $this->actingAs($this->ruwan)->get($this->url('manage/payments'))->assertForbidden();
        $this->actingAs($this->ruwan)->get($this->url("manage/payments/{$p->id}/slip"))->assertForbidden();
        $this->assertStringNotContainsString('storage/payments', $this->actingAs($this->owner)->get($this->url("manage/payments/{$p->id}"))->getContent());
    }

    public function test_a_teacher_with_payments_manages_fees_and_slips_of_own_classes_only(): void
    {
        $this->ruwan->update(['permissions' => ['lessons' => true, 'students' => true, 'payments' => true]]);
        $physics = $this->makeOffering($this->site, ['title' => 'Physics', 'fee' => 3000]);
        $nethmi = $this->makeStudent($this->site, '+94714445555', 'Nethmi');
        $other = $this->enrol($nethmi, $physics);

        // A special offer on his class, and given to Amaya.
        $this->actingAs($this->ruwan)->put($this->url("manage/classes/{$this->chemistry->id}"), [
            'title' => 'Chemistry', 'subject' => 'Chemistry', 'fee' => '2800', 'old_lessons_access' => 'forever', 'past_lessons_access' => '0',
            'grace_days' => '0', 'is_published' => '1', 'fees_sent' => '1', 'fees' => [['id' => '', 'name' => 'Special offer', 'amount' => '1500']],
        ])->assertSessionHasNoErrors()->assertRedirect();
        $offer = $this->in(fn () => OfferingFee::query()->where('name', 'Special offer')->firstOrFail());
        $this->actingAs($this->ruwan)->put($this->url("manage/enrolments/{$this->enrolment->id}/fee"), ['offering_fee_id' => $offer->id])->assertRedirect();
        $this->assertSame(1500.0, $this->in(fn () => $this->enrolment->fresh()->feeAmount()));

        $this->sendSlip()->assertSessionHasNoErrors();
        $this->assertSame('1500.00', (string) $this->payment()->amount);
        $this->actingAs($this->ruwan)->put($this->url("manage/payments/{$this->payment()->id}/approve"))->assertRedirect();

        // Not someone else's class.
        $this->actingAs($this->ruwan)->post($this->url("manage/enrolments/{$other->id}/cash"), ['months' => ['2027-02'], 'amount' => 3000])->assertNotFound();
    }

    public function test_cash_is_approved_at_once_and_fee_is_chosen_when_adding_to_a_class(): void
    {
        $this->actingAs($this->owner)->post($this->url("manage/enrolments/{$this->enrolment->id}/cash"), ['months' => ['2027-02'], 'amount' => 2800])
            ->assertRedirect();
        $p = $this->payment();
        $this->assertSame(['cash', 'approved', 'R-000001'], [$p->method, $p->status, $p->receipt_no]);
        $this->assertTrue($this->in(fn () => PaymentPeriod::query()->where('month', '2027-02')->exists()));

        $card = $this->in(fn () => $this->chemistry->fees()->create(['name' => 'Free card', 'amount' => 0, 'sort' => 1]));
        $kavindu = $this->makeStudent($this->site, '+94716667777', 'Kavindu');
        $sid = $this->in(fn () => $kavindu->student()->first()->id);
        $this->actingAs($this->owner)->post($this->url("manage/students/{$sid}/enrol"), ['offering_id' => $this->chemistry->id, 'offering_fee_id' => $card->id])->assertRedirect();
        $e = $this->in(fn () => Enrolment::query()->where('student_id', $sid)->firstOrFail());
        $this->assertTrue($e->isFree());
        $this->actingAs($kavindu)->get($this->url("classes/{$this->chemistry->slug}/pay"))->assertNotFound(); // nothing to pay
    }

    public function test_the_owner_sets_up_to_two_bank_accounts(): void
    {
        $this->actingAs($this->owner)->put($this->url('manage/settings/payments'), [
            'accounts' => [['bank' => 'HNB', 'branch' => 'Colombo', 'name' => 'Apex', 'number' => '1111'], ['bank' => '', 'number' => '']],
            'payment_note' => 'Use your code.',
        ])->assertRedirect();
        $this->assertCount(1, $this->site->fresh()->bank_accounts);
        $this->actingAs($this->owner)->put($this->url('manage/settings/payments'), ['accounts' => [['bank' => 'A', 'number' => '1'], ['bank' => 'B', 'number' => '2'], ['bank' => 'C', 'number' => '3']]])
            ->assertSessionHasErrors('accounts');
    }
}
