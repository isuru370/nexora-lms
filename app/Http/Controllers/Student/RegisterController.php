<?php

namespace App\Http\Controllers\Student;

use App\Http\Controllers\Controller;
use App\Http\Requests\Student\RegisterRequest;
use App\Models\VerificationCode;
use App\Services\Auth\OtpService;
use App\Services\Students\RegisterStudent;
use App\Tenancy\CurrentTeacher;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Registration in two steps:
 *  1. the details (kept in the session, password already hashed), and a
 *     code to the mobile (and one to the email, if one was given)
 *  2. the code(s): only then is the account created
 */
class RegisterController extends Controller
{
    private const SESSION = 'student_register';

    private const MINUTES = 30;

    public function __construct(private CurrentTeacher $current, private OtpService $otp) {}

    public function create(): View
    {
        return view('student.auth.register');
    }

    public function store(RegisterRequest $request): RedirectResponse
    {
        $data = $request->validated();
        $site = $this->current->require();

        $this->otp->send($site, VerificationCode::SMS, $data['phone'], VerificationCode::REGISTER, (string) $request->ip(), 'phone');

        if ($data['email']) {
            $this->otp->send($site, VerificationCode::EMAIL, $data['email'], VerificationCode::REGISTER, (string) $request->ip(), 'email');
        }

        $request->session()->put(self::SESSION, [
            'site' => $site->id,
            'name' => $data['name'],
            'phone' => $data['phone'],
            'email' => $data['email'],
            'school' => $data['school'] ?? null,
            'grade' => $data['grade'] ?? null,
            'password' => Hash::make($data['password']),
            'until' => now()->addMinutes(self::MINUTES)->getTimestamp(),
        ]);

        return redirect()->route('student.register.verify');
    }

    public function verifyForm(Request $request): View|RedirectResponse
    {
        $pending = $this->pending($request);

        if ($pending === null) {
            return redirect()->route('student.register');
        }

        return view('student.auth.verify', ['pending' => $pending]);
    }

    public function verify(Request $request, RegisterStudent $register): RedirectResponse
    {
        $pending = $this->pending($request);

        if ($pending === null) {
            return redirect()->route('student.register')->withErrors(['phone' => __('Please fill in your details again.')]);
        }

        $phoneDone = (bool) ($pending['phone_ok'] ?? false);

        $request->validate([
            'phone_code' => [$phoneDone ? 'exclude' : 'required', 'string', 'max:10'],
            'email_code' => [$pending['email'] ? 'required' : 'exclude', 'string', 'max:10'],
        ]);

        $site = $this->current->require();

        if (! $phoneDone) {
            $this->otp->verify($site, VerificationCode::SMS, $pending['phone'], VerificationCode::REGISTER, (string) $request->input('phone_code'), 'phone_code');
        }

        if ($pending['email']) {
            try {
                $this->otp->verify($site, VerificationCode::EMAIL, $pending['email'], VerificationCode::REGISTER, (string) $request->input('email_code'), 'email_code');
            } catch (ValidationException $e) {
                // The mobile code is used up now: ask for the email code only.
                $request->session()->put(self::SESSION.'.phone_ok', true);

                throw $e;
            }
        }

        $user = $register->handle([
            'name' => $pending['name'],
            'phone' => $pending['phone'],
            'email' => $pending['email'],
            'school' => $pending['school'],
            'grade' => $pending['grade'],
            'password' => $pending['password'],
            'phone_verified' => true,
            'email_verified' => (bool) $pending['email'],
        ]);

        $request->session()->forget(self::SESSION);
        Auth::login($user);
        $request->session()->regenerate();

        return redirect()->route('student.dashboard')
            ->with('status', __('Welcome, :name! Your account is ready.', ['name' => $user->name]));
    }

    public function resend(Request $request): RedirectResponse
    {
        $pending = $this->pending($request);

        if ($pending === null) {
            return redirect()->route('student.register');
        }

        $channel = $request->input('channel') === VerificationCode::EMAIL && $pending['email']
            ? VerificationCode::EMAIL
            : VerificationCode::SMS;

        $this->otp->send(
            $this->current->require(),
            $channel,
            $channel === VerificationCode::EMAIL ? $pending['email'] : $pending['phone'],
            VerificationCode::REGISTER,
            (string) $request->ip(),
            $channel === VerificationCode::EMAIL ? 'email_code' : 'phone_code',
        );

        return back()->with('status', $channel === VerificationCode::EMAIL
            ? __('A new code was sent to your email.')
            : __('A new code was sent to your mobile.'));
    }

    /**
     * @return array<string, mixed>|null
     */
    private function pending(Request $request): ?array
    {
        $pending = $request->session()->get(self::SESSION);

        if (! is_array($pending)
            || ($pending['site'] ?? null) !== $this->current->id()
            || ($pending['until'] ?? 0) < now()->getTimestamp()) {
            return null;
        }

        return $pending;
    }
}
