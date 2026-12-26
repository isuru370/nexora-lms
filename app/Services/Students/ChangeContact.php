<?php

namespace App\Services\Students;

use App\Models\Teacher;
use App\Models\User;
use App\Models\VerificationCode;
use App\Services\Auth\OtpService;
use App\Services\Sms\SmsSender;
use App\Support\AuditLogger;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

/**
 * A student changes their login mobile or email:
 *
 *   1. their current password (someone holding an unlocked phone cannot
 *      take the account), and the new number / email
 *   2. a code sent to the NEW number / email
 *   3. only then it changes; the old number is told
 *
 * The number being changed waits in the session, never in the database.
 * Staff who may see contacts change them directly (StudentController).
 */
class ChangeContact
{
    private const SESSION = 'contact_change';

    public function __construct(private OtpService $otp, private SmsSender $sms) {}

    /**
     * @param  'sms'|'email'  $channel
     */
    public function start(Teacher $site, User $user, string $channel, string $value, string $password, string $ip): void
    {
        if (! Hash::check($password, $user->password)) {
            throw ValidationException::withMessages(['password' => __('The password is not correct.')]);
        }

        $field = $channel === VerificationCode::SMS ? 'phone' : 'email';
        $current = $channel === VerificationCode::SMS ? $user->phone : mb_strtolower((string) $user->email);

        if ($value === $current) {
            throw ValidationException::withMessages([$field => __('This is already your :what.', ['what' => $field === 'phone' ? __('mobile number') : __('email')])]);
        }

        $this->otp->send($site, $channel, $value, $this->purpose($channel), $ip, $field);
        session()->put(self::SESSION, ['user' => $user->id, 'channel' => $channel, 'value' => $value]);
    }

    /**
     * @return array{channel: string, value: string}|null
     */
    public function pending(User $user): ?array
    {
        $pending = session(self::SESSION);

        return is_array($pending) && ($pending['user'] ?? null) === $user->id ? $pending : null;
    }

    public function confirm(Teacher $site, User $user, string $code): string
    {
        $pending = $this->pending($user) ?? throw ValidationException::withMessages(['code' => __('Start again: the change has expired.')]);
        $this->otp->verify($site, $pending['channel'], $pending['value'], $this->purpose($pending['channel']), $code, 'code');

        if ($pending['channel'] === VerificationCode::SMS) {
            $old = $user->phone;
            $user->forceFill(['phone' => $pending['value'], 'phone_verified_at' => now()])->save();
            AuditLogger::log('student.phone_changed', $user, ['by' => 'student']);

            if ($old) {
                $this->sms->send($old, __('Your mobile number on :site was changed. If this was not you, contact :site now.', ['site' => $site->display_name]));
            }
        } else {
            $user->forceFill(['email' => $pending['value'], 'email_verified_at' => now()])->save();
            AuditLogger::log('student.email_changed', $user, ['by' => 'student']);
        }

        session()->forget(self::SESSION);

        return $pending['channel'];
    }

    /**
     * The email is optional: it can go, as long as the mobile was checked.
     */
    public function removeEmail(User $user, string $password): void
    {
        if (! Hash::check($password, $user->password)) {
            throw ValidationException::withMessages(['password' => __('The password is not correct.')]);
        }

        if (! $user->phone_verified_at) {
            throw ValidationException::withMessages(['password' => __('Your mobile number is not checked yet, so the email has to stay.')]);
        }

        $user->forceFill(['email' => null, 'email_verified_at' => null])->save();
        AuditLogger::log('student.email_removed', $user, ['by' => 'student']);
    }

    private function purpose(string $channel): string
    {
        return $channel === VerificationCode::SMS ? 'change-phone' : 'change-email';
    }
}
