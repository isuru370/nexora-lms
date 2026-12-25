<?php

namespace App\Http\Controllers\Student;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\Auth\LoginService;
use App\Services\Auth\StudentLogin;
use App\Tenancy\CurrentTeacher;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

/**
 * Student login: mobile number or verified email, and password. When the
 * same mobile and password fit more than one student (brothers and sisters),
 * they pick their name.
 */
class AuthController extends Controller
{
    private const CHOOSE = 'student_choose';

    public function __construct(private LoginService $login, private StudentLogin $students, private CurrentTeacher $current) {}

    public function create(): View
    {
        return view('student.auth.login');
    }

    public function store(Request $request): RedirectResponse
    {
        // "phone" is still accepted for old forms and the app.
        $request->merge(['login' => $request->input('login', $request->input('phone'))]);

        $data = $request->validate([
            'login' => ['required', 'string', 'max:150'],
            'password' => ['required', 'string'],
            'remember' => ['nullable', 'boolean'],
        ]);

        $matches = $this->students->attempt($request, (int) $this->current->id(), $data['login'], $data['password']);

        if ($matches->count() > 1) {
            $request->session()->put(self::CHOOSE, [
                'site' => $this->current->id(),
                'ids' => $matches->pluck('id')->all(),
                'remember' => $request->boolean('remember'),
                'until' => now()->addMinutes(5)->getTimestamp(),
            ]);

            return redirect()->route('student.login.choose');
        }

        return $this->logIn($request, $matches->first(), $request->boolean('remember'));
    }

    public function chooseForm(Request $request): View|RedirectResponse
    {
        $choice = $this->choice($request);

        if ($choice === null) {
            return redirect()->route('student.login');
        }

        return view('student.auth.choose', [
            'accounts' => $this->accounts($choice['ids']),
            'action' => route('student.login.choose.store'),
            'title' => __('Who are you?'),
        ]);
    }

    public function choose(Request $request): RedirectResponse
    {
        $choice = $this->choice($request);

        if ($choice === null) {
            return redirect()->route('student.login');
        }

        $id = (int) $request->input('account');
        abort_unless(in_array($id, $choice['ids'], true), 403);

        $request->session()->forget(self::CHOOSE);

        return $this->logIn($request, $this->accounts([$id])->firstOrFail(), (bool) $choice['remember']);
    }

    public function destroy(Request $request): RedirectResponse
    {
        $this->login->logout($request);

        return redirect()->route('tenant.home');
    }

    private function logIn(Request $request, User $user, bool $remember): RedirectResponse
    {
        Auth::login($user, $remember);
        $request->session()->regenerate();
        $user->forceFill(['last_login_at' => now()])->save();

        return redirect()->intended(route('student.dashboard'));
    }

    /**
     * @return array{site: int, ids: list<int>, remember: bool, until: int}|null
     */
    private function choice(Request $request): ?array
    {
        $choice = $request->session()->get(self::CHOOSE);

        if (! is_array($choice) || ($choice['site'] ?? null) !== $this->current->id() || ($choice['until'] ?? 0) < now()->getTimestamp()) {
            return null;
        }

        return $choice;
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
