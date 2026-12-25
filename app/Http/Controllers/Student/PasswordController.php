<?php

namespace App\Http\Controllers\Student;

use App\Enums\Role;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Models\VerificationCode;
use App\Services\Auth\OtpService;
use App\Services\Auth\PasswordLinks;
use App\Services\Auth\StudentLogin;
use App\Support\AuditLogger;
use App\Support\Phone;
use App\Tenancy\CurrentTeacher;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Exceptions\InvalidSignatureException;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rules\Password;
use Illuminate\View\View;

/**
 * "Forgot password?" for students:
 *  1. mobile or verified email -> a code is sent
 *  2. the code -> (pick your name if several share it) -> new password
 *
 * Step 1 answers the same whether or not the number is registered.
 */
class PasswordController extends Controller
{
    private const SESSION = 'student_reset';

    public function __construct(private CurrentTeacher $current, private OtpService $otp, private StudentLogin $students) {}

    public function request(): View
    {
        return view('student.auth.forgot-password');
    }

    public function send(Request $request): RedirectResponse
    {
        $data = $request->validate(['login' => ['required', 'string', 'max:150']]);
        $login = trim($data['login']);
        $isEmail = str_contains($login, '@');
        $destination = $isEmail ? mb_strtolower($login) : Phone::normalize($login);

        if ($destination === null) {
            return back()->withErrors(['login' => __('Enter your mobile number or email.')])->withInput();
        }

        $channel = $isEmail ? VerificationCode::EMAIL : VerificationCode::SMS;

        if ($this->students->accountsFor((int) $this->current->id(), $destination)->isNotEmpty()) {
            $this->otp->send($this->current->require(), $channel, $destination, VerificationCode::RESET, (string) $request->ip(), 'login');
        }

        $request->session()->put(self::SESSION, [
            'site' => $this->current->id(),
            'channel' => $channel,
            'destination' => $destination,
            'until' => now()->addMinutes(15)->getTimestamp(),
        ]);

        return redirect()->route('student.password.reset');
    }

    public function resetForm(Request $request): View|RedirectResponse
    {
        $reset = $this->reset($request);

        if ($reset === null) {
            return redirect()->route('student.password.request');
        }

        $accounts = isset($reset['ids']) ? $this->accounts($reset['ids']) : collect();

        return view('student.auth.reset-password', [
            'reset' => $reset,
            'verified' => isset($reset['ids']),
            'accounts' => $accounts,
        ]);
    }

    /**
     * Step 2a: the code. Step 2b: new password (and which account).
     */
    public function update(Request $request): RedirectResponse
    {
        $reset = $this->reset($request);

        if ($reset === null) {
            return redirect()->route('student.password.request');
        }

        if (! isset($reset['ids'])) {
            $request->validate(['code' => ['required', 'string', 'max:10']]);

            $this->otp->verify($this->current->require(), $reset['channel'], $reset['destination'], VerificationCode::RESET, (string) $request->input('code'), 'code');

            $ids = $this->students->accountsFor((int) $this->current->id(), $reset['destination'])->pluck('id')->all();
            $request->session()->put(self::SESSION.'.ids', $ids);

            return redirect()->route('student.password.reset');
        }

        $data = $request->validate([
            'account' => [count($reset['ids']) > 1 ? 'required' : 'nullable', 'integer'],
            'password' => ['required', 'confirmed', Password::min(8)],
        ]);

        $id = count($reset['ids']) > 1 ? (int) $data['account'] : (int) $reset['ids'][0];
        abort_unless(in_array($id, $reset['ids'], true), 403);

        /** @var User $user */
        $user = $this->accounts([$id])->firstOrFail();
        $user->forceFill(['password' => $data['password'], 'remember_token' => null])->save();
        AuditLogger::log('student.password_reset', $user);

        $request->session()->forget(self::SESSION);
        Auth::login($user);
        $request->session()->regenerate();

        return redirect()->route('student.dashboard')->with('status', __('Password changed. Welcome back, :name!', ['name' => $user->name]));
    }

    /**
     * A link from the site owner (signed, 24 hours, works once).
     */
    public function linkForm(Request $request, User $user, string $fingerprint, PasswordLinks $links): View
    {
        $this->guardLink($user, $fingerprint, $links);

        return view('student.auth.set-password', ['user' => $user, 'action' => $request->fullUrl()]);
    }

    public function linkUpdate(Request $request, User $user, string $fingerprint, PasswordLinks $links): RedirectResponse
    {
        $this->guardLink($user, $fingerprint, $links);

        $data = $request->validate(['password' => ['required', 'confirmed', Password::min(8)]]);
        $user->forceFill(['password' => $data['password'], 'remember_token' => null])->save();
        AuditLogger::log('student.password_set', $user);

        Auth::login($user);
        $request->session()->regenerate();

        return redirect()->route('student.dashboard')->with('status', __('Password saved. Welcome back, :name!', ['name' => $user->name]));
    }

    private function guardLink(User $user, string $fingerprint, PasswordLinks $links): void
    {
        $ok = $user->teacher_id === $this->current->id()
            && $user->hasRole(Role::Student)
            && $user->isActive()
            && $links->stillValid($user, $fingerprint);

        if (! $ok) {
            throw new InvalidSignatureException;
        }
    }

    /**
     * @return array<string, mixed>|null
     */
    private function reset(Request $request): ?array
    {
        $reset = $request->session()->get(self::SESSION);

        if (! is_array($reset) || ($reset['site'] ?? null) !== $this->current->id() || ($reset['until'] ?? 0) < now()->getTimestamp()) {
            return null;
        }

        return $reset;
    }

    /**
     * @param  list<int>  $ids
     * @return Collection<int, User>
     */
    private function accounts(array $ids)
    {
        return User::query()->with('student')
            ->where('teacher_id', $this->current->id())
            ->whereIn('id', $ids)
            ->where('status', 'active')
            ->orderBy('name')
            ->get();
    }
}
