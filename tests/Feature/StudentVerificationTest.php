<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\Teacher;
use App\Models\User;
use App\Models\VerificationCode;
use App\Notifications\EmailCode;
use App\Services\Sms\SmsSender;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\Notification;
use Tests\Concerns\BuildsTenant;
use Tests\Fakes\FakeSms;
use Tests\TestCase;

/**
 * Registration with an SMS code (and an email code when an email is given),
 * login by mobile or verified email, brothers and sisters on one number,
 * and "forgot password" by code.
 */
class StudentVerificationTest extends TestCase
{
    use BuildsTenant, RefreshDatabase;

    private Teacher $kasun;

    private FakeSms $sms;

    protected function setUp(): void
    {
        parent::setUp();

        Notification::fake();
        $this->sms = new FakeSms;
        $this->app->instance(SmsSender::class, $this->sms);
        $this->kasun = $this->makeTeacher('kasun');
    }

    /**
     * @return array<string, string>
     */
    private function form(array $overrides = []): array
    {
        return array_merge([
            'name' => 'Amaya Silva',
            'phone' => '071 234 5678',
            'email' => '',
            'grade' => '2027 A/L',
            'password' => 'secret-pass',
            'password_confirmation' => 'secret-pass',
        ], $overrides);
    }

    private function emailCode(string $email): ?string
    {
        $code = null;

        Notification::assertSentTo(new AnonymousNotifiable, EmailCode::class, function (EmailCode $n, array $channels, AnonymousNotifiable $notifiable) use ($email, &$code) {
            if (($notifiable->routes['mail'] ?? null) === $email) {
                $code = $n->code;

                return true;
            }

            return false;
        });

        return $code;
    }

    private function register(array $overrides = []): void
    {
        $this->post($this->tenantUrl('kasun', 'register'), $this->form($overrides))
            ->assertRedirect($this->tenantUrl('kasun', 'register/verify'));
    }

    public function test_no_account_is_made_before_the_mobile_code_is_entered(): void
    {
        $this->register();

        $this->assertSame(0, User::query()->where('role', Role::Student->value)->count());
        $this->assertNotNull($this->sms->lastCodeFor('+94712345678'));
        $this->assertGuest();

        // Only a hash of the code is stored.
        $row = VerificationCode::query()->firstOrFail();
        $this->assertNotSame($this->sms->lastCodeFor('+94712345678'), $row->code_hash);
    }

    public function test_a_wrong_code_does_not_make_an_account(): void
    {
        $this->register();
        $right = $this->sms->lastCodeFor('+94712345678');
        $wrong = $right === '000000' ? '111111' : '000000';

        $this->post($this->tenantUrl('kasun', 'register/verify'), ['phone_code' => $wrong])
            ->assertSessionHasErrors('phone_code');

        $this->assertSame(0, User::query()->where('role', Role::Student->value)->count());
    }

    public function test_a_code_stops_working_after_five_wrong_tries(): void
    {
        $this->register();
        $right = $this->sms->lastCodeFor('+94712345678');
        $wrong = $right === '000000' ? '111111' : '000000';

        foreach (range(1, 5) as $ignored) {
            $this->post($this->tenantUrl('kasun', 'register/verify'), ['phone_code' => $wrong]);
        }

        $this->post($this->tenantUrl('kasun', 'register/verify'), ['phone_code' => $right])
            ->assertSessionHasErrors('phone_code');
        $this->assertGuest();
    }

    public function test_a_code_expires(): void
    {
        $this->register();
        $code = $this->sms->lastCodeFor('+94712345678');

        $this->travel(6)->minutes();

        $this->post($this->tenantUrl('kasun', 'register/verify'), ['phone_code' => $code])
            ->assertSessionHasErrors('phone_code');
    }

    public function test_only_one_code_a_minute(): void
    {
        $this->register();

        $this->post($this->tenantUrl('kasun', 'register/resend'), ['channel' => 'sms'])
            ->assertSessionHasErrors('phone_code');
        $this->assertCount(1, $this->sms->sent);

        $this->travel(61)->seconds();

        $this->post($this->tenantUrl('kasun', 'register/resend'), ['channel' => 'sms'])->assertSessionHasNoErrors();
        $this->assertCount(2, $this->sms->sent);
    }

    public function test_with_an_email_both_codes_are_needed_and_both_are_verified(): void
    {
        $this->register(['email' => 'Amaya@Example.com']);
        $phoneCode = $this->sms->lastCodeFor('+94712345678');
        $emailCode = $this->emailCode('amaya@example.com');
        $this->assertNotNull($emailCode);

        $this->post($this->tenantUrl('kasun', 'register/verify'), ['phone_code' => $phoneCode])
            ->assertSessionHasErrors('email_code');

        $this->post($this->tenantUrl('kasun', 'register/verify'), ['phone_code' => $phoneCode, 'email_code' => $emailCode])
            ->assertRedirect($this->tenantUrl('kasun', 'dashboard'));

        $user = User::query()->where('email', 'amaya@example.com')->firstOrFail();
        $this->assertNotNull($user->phone_verified_at);
        $this->assertNotNull($user->email_verified_at);
    }

    public function test_a_wrong_email_code_keeps_the_right_mobile_code(): void
    {
        $this->register(['email' => 'amaya@example.com']);
        $phoneCode = $this->sms->lastCodeFor('+94712345678');
        $emailCode = $this->emailCode('amaya@example.com');

        $this->post($this->tenantUrl('kasun', 'register/verify'), ['phone_code' => $phoneCode, 'email_code' => $emailCode === '999999' ? '888888' : '999999'])
            ->assertSessionHasErrors('email_code');

        // The mobile code is used up, so only the email code is asked for now.
        $this->post($this->tenantUrl('kasun', 'register/verify'), ['email_code' => $emailCode])
            ->assertRedirect($this->tenantUrl('kasun', 'dashboard'));
    }

    public function test_brothers_and_sisters_can_share_a_mobile(): void
    {
        $this->makeStudent($this->kasun, '+94712345678', 'Kavindu Silva');

        $this->register(['name' => 'Amaya Silva']);
        $this->post($this->tenantUrl('kasun', 'register/verify'), ['phone_code' => $this->sms->lastCodeFor('+94712345678')])
            ->assertRedirect($this->tenantUrl('kasun', 'dashboard'));

        $this->assertSame(2, User::query()->where('teacher_id', $this->kasun->id)->where('phone', '+94712345678')->count());
    }

    public function test_the_password_says_which_child_logs_in(): void
    {
        $kavindu = $this->makeStudent($this->kasun, '+94712345678', 'Kavindu Silva');
        $amaya = $this->makeStudent($this->kasun, '+94712345678', 'Amaya Silva');
        $amaya->forceFill(['password' => 'amaya-pass'])->save();

        $this->post($this->tenantUrl('kasun', 'login'), ['login' => '0712345678', 'password' => 'amaya-pass'])
            ->assertRedirect($this->tenantUrl('kasun', 'dashboard'));
        $this->assertAuthenticatedAs($amaya);

        $this->post($this->tenantUrl('kasun', 'logout'));

        $this->post($this->tenantUrl('kasun', 'login'), ['login' => '0712345678', 'password' => 'password'])
            ->assertRedirect($this->tenantUrl('kasun', 'dashboard'));
        $this->assertAuthenticatedAs($kavindu);
    }

    public function test_same_mobile_and_same_password_asks_who_you_are(): void
    {
        $kavindu = $this->makeStudent($this->kasun, '+94712345678', 'Kavindu Silva');
        $amaya = $this->makeStudent($this->kasun, '+94712345678', 'Amaya Silva');
        $other = $this->makeStudent($this->kasun, '+94719999999', 'Other Child');

        $this->post($this->tenantUrl('kasun', 'login'), ['login' => '0712345678', 'password' => 'password'])
            ->assertRedirect($this->tenantUrl('kasun', 'login/choose'));
        $this->assertGuest();

        $this->get($this->tenantUrl('kasun', 'login/choose'))
            ->assertOk()->assertSee('Who are you?')->assertSee('Kavindu Silva')->assertSee('Amaya Silva')->assertDontSee('Other Child');

        // Someone not in the list cannot be picked.
        $this->post($this->tenantUrl('kasun', 'login/choose'), ['account' => $other->id])->assertForbidden();
        $this->assertGuest();

        $this->post($this->tenantUrl('kasun', 'login/choose'), ['account' => $amaya->id])
            ->assertRedirect($this->tenantUrl('kasun', 'dashboard'));
        $this->assertAuthenticatedAs($amaya);
        $this->assertNotSame($kavindu->id, auth()->id());
    }

    public function test_login_with_a_verified_email_only(): void
    {
        $student = $this->makeStudent($this->kasun, '+94712345678', 'Amaya Silva');
        $student->forceFill(['email' => 'amaya@example.com'])->save();

        $this->post($this->tenantUrl('kasun', 'login'), ['login' => 'amaya@example.com', 'password' => 'password'])
            ->assertSessionHasErrors('login');
        $this->assertGuest();

        $student->forceFill(['email_verified_at' => now()])->save();

        $this->post($this->tenantUrl('kasun', 'login'), ['login' => 'Amaya@Example.com', 'password' => 'password'])
            ->assertRedirect($this->tenantUrl('kasun', 'dashboard'));
        $this->assertAuthenticatedAs($student);
    }

    public function test_a_student_sharing_the_owners_mobile_does_not_block_the_owner(): void
    {
        $this->makeStudent($this->kasun, '+94770000001', 'Owner Child');

        $this->post($this->tenantUrl('kasun', 'manage/login'), ['login' => '077 000 0001', 'password' => 'password'])
            ->assertRedirect($this->tenantUrl('kasun', 'manage'));
        $this->assertAuthenticatedAs($this->ownerOf($this->kasun));
    }

    public function test_forgot_password_by_mobile_code(): void
    {
        $student = $this->makeStudent($this->kasun, '+94712345678', 'Amaya Silva');

        $this->post($this->tenantUrl('kasun', 'forgot-password'), ['login' => '0712345678'])
            ->assertRedirect($this->tenantUrl('kasun', 'reset-password'));
        $code = $this->sms->lastCodeFor('+94712345678');
        $this->assertNotNull($code);

        $this->post($this->tenantUrl('kasun', 'reset-password'), ['code' => $code])
            ->assertRedirect($this->tenantUrl('kasun', 'reset-password'));

        $this->post($this->tenantUrl('kasun', 'reset-password'), ['password' => 'brand-new-1', 'password_confirmation' => 'brand-new-1'])
            ->assertRedirect($this->tenantUrl('kasun', 'dashboard'));

        $this->assertAuthenticatedAs($student);
        $this->post($this->tenantUrl('kasun', 'logout'));
        $this->post($this->tenantUrl('kasun', 'login'), ['login' => '0712345678', 'password' => 'brand-new-1'])
            ->assertRedirect($this->tenantUrl('kasun', 'dashboard'));
    }

    public function test_forgot_password_with_a_shared_mobile_asks_whose(): void
    {
        $kavindu = $this->makeStudent($this->kasun, '+94712345678', 'Kavindu Silva');
        $amaya = $this->makeStudent($this->kasun, '+94712345678', 'Amaya Silva');

        $this->post($this->tenantUrl('kasun', 'forgot-password'), ['login' => '0712345678']);
        $this->post($this->tenantUrl('kasun', 'reset-password'), ['code' => $this->sms->lastCodeFor('+94712345678')]);

        $this->get($this->tenantUrl('kasun', 'reset-password'))->assertOk()->assertSee('Whose password?')->assertSee('Kavindu Silva');

        $this->post($this->tenantUrl('kasun', 'reset-password'), ['password' => 'brand-new-1', 'password_confirmation' => 'brand-new-1'])
            ->assertSessionHasErrors('account');

        $this->post($this->tenantUrl('kasun', 'reset-password'), ['account' => $amaya->id, 'password' => 'brand-new-1', 'password_confirmation' => 'brand-new-1'])
            ->assertRedirect($this->tenantUrl('kasun', 'dashboard'));
        $this->assertAuthenticatedAs($amaya);

        // Kavindu's password did not change.
        $this->assertTrue(password_verify('password', $kavindu->fresh()->password));
    }

    public function test_forgot_password_does_not_say_whether_a_number_is_registered(): void
    {
        $this->post($this->tenantUrl('kasun', 'forgot-password'), ['login' => '0715555555'])
            ->assertRedirect($this->tenantUrl('kasun', 'reset-password'));

        $this->assertCount(0, $this->sms->sent);
        $this->get($this->tenantUrl('kasun', 'reset-password'))->assertOk()->assertSee('a code is on its way');
    }

    public function test_codes_of_one_site_do_not_work_on_another(): void
    {
        $this->makeTeacher('nimal', ownerPhone: '+94770000002');
        $this->register();
        $code = $this->sms->lastCodeFor('+94712345678');

        // Same number registering on nimal's site: kasun's code is not valid there.
        $this->post($this->tenantUrl('nimal', 'register'), $this->form());
        $this->post($this->tenantUrl('nimal', 'register/verify'), ['phone_code' => $code === $this->sms->lastCodeFor('+94712345678') ? '000000' : $code])
            ->assertSessionHasErrors('phone_code');
    }

    public function test_pages_render(): void
    {
        $this->get($this->tenantUrl('kasun', 'register'))->assertOk()->assertSee('Email');
        $this->get($this->tenantUrl('kasun', 'login'))->assertOk()->assertSee('Mobile number or email')->assertSee('Forgot password?');
        $this->get($this->tenantUrl('kasun', 'forgot-password'))->assertOk();

        $this->register(['email' => 'amaya@example.com']);
        $this->get($this->tenantUrl('kasun', 'register/verify'))->assertOk()->assertSee('071 234 5678')->assertSee('amaya@example.com');
    }
}
