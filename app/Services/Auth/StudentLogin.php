<?php

namespace App\Services\Auth;

use App\Enums\Role;
use App\Models\User;
use App\Support\Phone;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;

/**
 * Student login with a mobile number or a verified email, and a password.
 *
 * One mobile (or email) may belong to brothers and sisters. Each has their
 * own password, so the password says who it is. When more than one of them
 * has the same password, the student picks their name next.
 */
class StudentLogin
{
    private const MAX_ATTEMPTS = 5;

    private const DECAY_SECONDS = 60;

    /**
     * Students of the current site with this mobile or verified email.
     *
     * @return Collection<int, User>
     */
    public function accountsFor(int $siteId, string $login): Collection
    {
        $login = trim($login);

        $query = User::query()
            ->with('student')
            ->where('teacher_id', $siteId)
            ->where('role', Role::Student->value)
            ->where('status', 'active');

        if (str_contains($login, '@')) {
            $query->where('email', mb_strtolower($login))->whereNotNull('email_verified_at');
        } else {
            $query->where('phone', Phone::normalize($login) ?? '-');
        }

        return $query->orderBy('name')->get();
    }

    /**
     * The accounts whose password matches (usually one).
     *
     * @return Collection<int, User>
     *
     * @throws ValidationException
     */
    public function attempt(Request $request, int $siteId, string $login, string $password): Collection
    {
        $key = 'student-login|'.$request->getHost().'|'.mb_strtolower(trim($login)).'|'.$request->ip();

        if (RateLimiter::tooManyAttempts($key, self::MAX_ATTEMPTS)) {
            throw ValidationException::withMessages(['login' => __('Too many attempts. Please try again in :seconds seconds.', [
                'seconds' => RateLimiter::availableIn($key),
            ])]);
        }

        $accounts = $this->accountsFor($siteId, $login);

        if ($accounts->isEmpty()) {
            // Same work as a real check, so the answer time does not tell
            // whether the number is registered.
            Hash::check($password, '$2y$12$'.str_repeat('a', 53));
        }

        $matches = $accounts
            ->filter(fn (User $user) => Hash::check($password, $user->getAuthPassword()))
            ->values();

        if ($matches->isEmpty()) {
            RateLimiter::hit($key, self::DECAY_SECONDS);

            throw ValidationException::withMessages(['login' => __('These details do not match our records.')]);
        }

        RateLimiter::clear($key);

        return $matches;
    }
}
