<?php

namespace App\Http\Controllers\Student;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Models\VerificationCode;
use App\Services\Students\ChangeContact;
use App\Services\Teachers\TeacherMedia;
use App\Support\AuditLogger;
use App\Support\Phone;
use App\Support\StudentProfile;
use App\Tenancy\CurrentTeacher;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * The student's own profile. The name is changed by the institute only;
 * mobile and email are changed with a code sent to the new one.
 */
class ProfileController extends Controller
{
    public function __construct(private ChangeContact $contacts) {}

    public function show(): View
    {
        $user = $this->user();

        return view('student.profile', [
            'user' => $user,
            'student' => $user->student,
            'pending' => $this->contacts->pending($user),
        ]);
    }

    public function update(Request $request, TeacherMedia $media): RedirectResponse
    {
        $user = $this->user();
        $request->merge(StudentProfile::prepare($request));
        $data = $request->validate(StudentProfile::rules(), StudentProfile::messages());

        StudentProfile::save($user->student, $data);

        if ($request->hasFile('photo')) {
            $media->storeStaffPhoto($user, $request->file('photo'));
        } elseif ($request->boolean('remove_photo')) {
            $media->removeStaffPhoto($user);
        }

        AuditLogger::log('student.profile_updated', $user->student, array_keys($user->student->getChanges()));

        return redirect()->route('student.profile')->with('status', __('Your profile is saved.'));
    }

    /**
     * Step 1: password + the new mobile or email -> a code to the new one.
     */
    public function startChange(Request $request, CurrentTeacher $current): RedirectResponse
    {
        $channel = $request->input('channel') === 'email' ? VerificationCode::EMAIL : VerificationCode::SMS;

        if ($channel === VerificationCode::SMS) {
            $request->merge(['phone' => Phone::normalize($request->input('phone')) ?? $request->input('phone')]);
        }

        $data = $request->validate([
            'password' => ['required', 'string'],
            'phone' => $channel === VerificationCode::SMS ? ['required', 'regex:/^\+94\d{9}$/'] : ['exclude'],
            'email' => $channel === VerificationCode::EMAIL ? ['required', 'email', 'max:150'] : ['exclude'],
        ], ['phone.regex' => __('Enter a valid mobile number, e.g. 077 123 4567.')]);

        $value = $channel === VerificationCode::SMS ? $data['phone'] : mb_strtolower(trim($data['email']));
        $this->contacts->start($current->require(), $this->user(), $channel, $value, $data['password'], (string) $request->ip());

        return redirect()->route('student.profile')->withFragment('login')
            ->with('status', $channel === VerificationCode::SMS
                ? __('We sent a code to :to. Enter it below.', ['to' => Phone::display($value)])
                : __('We sent a code to :to. Enter it below.', ['to' => $value]));
    }

    /**
     * Step 2: the code -> it changes.
     */
    public function confirmChange(Request $request, CurrentTeacher $current): RedirectResponse
    {
        $data = $request->validate(['code' => ['required', 'string', 'max:10']]);
        $channel = $this->contacts->confirm($current->require(), $this->user(), $data['code']);

        return redirect()->route('student.profile')->withFragment('login')
            ->with('status', $channel === VerificationCode::SMS ? __('Your mobile number is changed. Log in with it from now on.') : __('Your email is changed.'));
    }

    public function cancelChange(): RedirectResponse
    {
        session()->forget('contact_change');

        return redirect()->route('student.profile')->withFragment('login');
    }

    public function removeEmail(Request $request): RedirectResponse
    {
        $data = $request->validate(['password' => ['required', 'string']]);
        $this->contacts->removeEmail($this->user(), $data['password']);

        return redirect()->route('student.profile')->withFragment('login')->with('status', __('Your email was removed. Log in with your mobile number.'));
    }

    private function user(): User
    {
        /** @var User $user */
        $user = auth()->user();
        $user->loadMissing('student');

        return $user;
    }
}
