<?php

namespace App\Services\Auth;

use App\Models\Teacher;
use App\Models\VerificationCode;
use App\Notifications\EmailCode;
use App\Services\Sms\SmsSender;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;

/**
 * Sends and checks one-time codes (SMS or email) for one site.
 *
 *  - only a hash of the code is stored
 *  - a code works for a few minutes and only once
 *  - a few wrong tries and the code stops working
 *  - one code per minute and a daily limit per mobile / email, and a limit
 *    per IP, so nobody can use up the SMS credit
 */
class OtpService
{
    public function __construct(private SmsSender $sms) {}

    /**
     * @param  'sms'|'email'  $channel
     *
     * @throws ValidationException when too many codes were asked for
     */
    public function send(Teacher $site, string $channel, string $destination, string $purpose, string $ip, string $field): void
    {
        $config = config('nexora.otp');
        $destination = $this->normalise($channel, $destination);
        $base = "otp|{$site->id}|{$channel}|{$destination}";

        if (RateLimiter::tooManyAttempts($base.'|minute', 1)) {
            throw ValidationException::withMessages([$field => __('Please wait :seconds seconds before asking for a new code.', [
                'seconds' => RateLimiter::availableIn($base.'|minute'),
            ])]);
        }

        if (RateLimiter::tooManyAttempts($base.'|day', $config['daily_limit'])
            || RateLimiter::tooManyAttempts("otp-ip|{$ip}", 20)) {
            throw ValidationException::withMessages([$field => __('Too many codes were asked for. Please try again tomorrow.')]);
        }

        RateLimiter::hit($base.'|minute', $config['resend_seconds']);
        RateLimiter::hit($base.'|day', 86400);
        RateLimiter::hit("otp-ip|{$ip}", 3600);

        $code = $this->newCode((int) $config['length']);

        // Only the newest code for this purpose works.
        $this->pending($site, $channel, $destination, $purpose)->update(['used_at' => now()]);

        VerificationCode::create([
            'teacher_id' => $site->id,
            'channel' => $channel,
            'destination' => $destination,
            'purpose' => $purpose,
            'code_hash' => Hash::make($code),
            'expires_at' => now()->addMinutes((int) $config['minutes']),
        ]);

        if ($channel === VerificationCode::SMS) {
            $this->sms->send($destination, __(':code is your :site code. It works for :minutes minutes. Do not share it.', [
                'code' => $code,
                'site' => $site->display_name,
                'minutes' => $config['minutes'],
            ]));
        } else {
            Notification::route('mail', $destination)->notify(new EmailCode($site->display_name, $code, (int) $config['minutes']));
        }
    }

    /**
     * Checks a code and uses it up when it is right.
     *
     * @param  'sms'|'email'  $channel
     *
     * @throws ValidationException when the code is wrong, old or used up
     */
    public function verify(Teacher $site, string $channel, string $destination, string $purpose, string $code, string $field): void
    {
        $destination = $this->normalise($channel, $destination);
        $row = $this->pending($site, $channel, $destination, $purpose)->latest('id')->first();
        $code = preg_replace('/\D/', '', $code) ?? '';

        if ($row === null || $row->expires_at->isPast() || $row->attempts >= (int) config('nexora.otp.max_attempts')) {
            throw ValidationException::withMessages([$field => __('This code has expired. Ask for a new code.')]);
        }

        if (! Hash::check($code, $row->code_hash)) {
            $row->increment('attempts');

            throw ValidationException::withMessages([$field => __('The code is not correct.')]);
        }

        $row->forceFill(['used_at' => now()])->save();
    }

    /**
     * @return Builder<VerificationCode>
     */
    private function pending(Teacher $site, string $channel, string $destination, string $purpose)
    {
        return VerificationCode::query()
            ->where('teacher_id', $site->id)
            ->where('channel', $channel)
            ->where('destination', $destination)
            ->where('purpose', $purpose)
            ->whereNull('used_at');
    }

    private function normalise(string $channel, string $destination): string
    {
        return $channel === VerificationCode::EMAIL ? mb_strtolower(trim($destination)) : trim($destination);
    }

    private function newCode(int $length): string
    {
        return str_pad((string) random_int(0, 10 ** $length - 1), $length, '0', STR_PAD_LEFT);
    }
}
