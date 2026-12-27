<?php

namespace App\Http\Controllers\Manage;

use App\Enums\EnrolmentStatus;
use App\Http\Controllers\Controller;
use App\Models\Enrolment;
use App\Models\Offering;
use App\Models\PaymentLine;
use App\Models\Receipt;
use App\Models\Student;
use App\Models\User;
use App\Services\Auth\PasswordLinks;
use App\Services\Payments\Payments;
use App\Services\Students\MonthStatus;
use App\Services\Teachers\TeacherMedia;
use App\Support\AuditLogger;
use App\Support\Month;
use App\Support\Phone;
use App\Support\StudentProfile;
use App\Tenancy\CurrentTeacher;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Staff Students page. Needs the "students" permission (the owner always
 * has it). An institute teacher sees only students of their own classes,
 * without mobile numbers or emails.
 */
class StudentController extends Controller
{
    public function index(Request $request): View
    {
        $user = $this->user();
        $search = trim((string) $request->query('q'));
        $offerings = Offering::query()->manageableBy($user)->orderBy('title')->get(['id', 'title', 'type']);
        $offeringId = (int) $request->query('class') ?: null;
        $paid = $request->query('paid'); // yes | no | null
        $month = Month::current();

        // The class filter only accepts this user's classes.
        if ($offeringId && ! $offerings->contains('id', $offeringId)) {
            $offeringId = null;
        }

        $students = Student::query()
            ->visibleTo($user)
            ->with(['user'])
            ->withCount(['enrolments as classes_count' => fn (Builder $q) => $q
                ->where('status', EnrolmentStatus::Active->value)
                ->whereIn('offering_id', $offerings->pluck('id'))])
            ->when($search !== '', fn (Builder $q) => $q->where(function (Builder $q) use ($search, $user) {
                $q->where('student_code', 'like', "%{$search}%")
                    ->orWhereHas('user', function (Builder $q) use ($search, $user) {
                        $q->where('name', 'like', "%{$search}%");

                        // Searching by mobile only for those who may see mobiles.
                        if ($user->seesStudentContacts() && ($phone = Phone::normalize($search))) {
                            $q->orWhere('phone', $phone);
                        }
                    });
            }))
            ->when($offeringId, fn (Builder $q) => $q->whereHas('enrolments', fn (Builder $q) => $q
                ->where('offering_id', $offeringId)->where('status', EnrolmentStatus::Active->value)))
            ->when(in_array($paid, ['yes', 'no'], true), function (Builder $q) use ($paid, $month, $offeringId, $offerings) {
                $covered = fn (Builder $q) => $q->whereIn('offering_id', $offeringId ? [$offeringId] : $offerings->pluck('id'))
                    ->where('status', EnrolmentStatus::Active->value)
                    ->whereHas('periods', fn (Builder $q) => $q->where('month', $month));

                $paid === 'yes' ? $q->whereHas('enrolments', $covered) : $q->whereDoesntHave('enrolments', $covered);
            })
            ->latest('id')
            ->paginate(25)
            ->withQueryString();

        return view('manage.students.index', [
            'students' => $students,
            'offerings' => $offerings,
            'filters' => ['q' => $search, 'class' => $offeringId, 'paid' => $paid],
            'month' => $month,
            'showContacts' => $user->seesStudentContacts(),
        ]);
    }

    public function show(Student $student, MonthStatus $months, Payments $payments): View
    {
        $user = $this->ensureVisible($student);
        $manageable = Offering::query()->manageableBy($user)->with('fees')->get();

        $enrolments = $student->enrolments()
            ->whereIn('offering_id', $manageable->pluck('id'))
            ->with(['offering.instructor', 'offering.fees', 'feeOption', 'periods', 'overrides' => fn ($q) => $q->latest('id'),
                'paymentLines' => fn ($q) => $q->with('payment')->latest('id')->limit(5)])
            ->latest('id')
            ->get();

        return view('manage.students.show', [
            'student' => $student->load('user'),
            'enrolments' => $enrolments,
            'months' => $enrolments->mapWithKeys(fn (Enrolment $e) => [
                $e->id => $e->offering->isClass() ? $months->months($e) : [],
            ]),
            'joinable' => $manageable->whereNotIn('id', $student->enrolments()->pluck('offering_id'))->sortBy('title'),
            'showContacts' => $user->seesStudentContacts(),
            'canEdit' => ! $user->isInstructor(),
            // Fee options: anyone with the "payments" permission (a teacher: own classes).
            'canFees' => $user->hasPermission('payments'),
            // Cash and slips: the owner and assistants only.
            'canMoney' => $canMoney = ! $user->isInstructor() && $user->hasPermission('payments'),
            // Read only list of this class's payments (Settings → Teachers).
            'seesPayments' => $canMoney || $user->seesClassPayments(),
            'admissionState' => $canMoney ? $payments->admissionState($student) : 'none',
            'asksAdmission' => $canMoney && app(CurrentTeacher::class)->require()->asksAdmission(),
            'admissionReceipt' => $canMoney && $student->admission === Student::ADMISSION_PAID
                ? Receipt::query()->valid()->where('student_id', $student->id)
                    ->whereHas('payment.lines', fn ($q) => $q->where('kind', PaymentLine::ADMISSION))->latest('id')->first()
                : null,
            'isOwner' => $user->isOwner(),
            'resetLink' => session('reset_link'),
        ]);
    }

    /**
     * The whole profile (owner and assistants who see contacts). The login
     * mobile / email change here only when the student cannot get a code
     * (e.g. a lost phone); it is logged.
     */
    public function update(Request $request, Student $student, TeacherMedia $media): RedirectResponse
    {
        $user = $this->ensureVisible($student);
        abort_if($user->isInstructor(), 403);

        $request->merge(StudentProfile::prepare($request));
        if ($request->has('phone')) {
            $request->merge(['phone' => Phone::normalize($request->input('phone')) ?? $request->input('phone')]);
        }
        $data = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'phone' => [Rule::requiredIf($request->has('phone')), 'regex:/^\+94\d{9}$/'],
            'email' => ['nullable', 'email', 'max:150'],
            ...StudentProfile::rules(),
        ], [...StudentProfile::messages(), 'phone.regex' => __('Enter a valid mobile number, e.g. 077 123 4567.')]);

        $account = $student->user;
        $account->update(['name' => $data['name']]);

        if ($request->has('phone') && $data['phone'] !== $account->phone) {
            $account->forceFill(['phone' => $data['phone'], 'phone_verified_at' => now()])->save();
            AuditLogger::log('student.phone_changed', $account, ['by' => 'staff', 'staff' => $user->id]);
        }

        $email = ($data['email'] ?? null) ? mb_strtolower(trim($data['email'])) : null;
        if ($request->has('email') && $email !== $account->email) {
            $account->forceFill(['email' => $email, 'email_verified_at' => $email ? now() : null])->save();
            AuditLogger::log('student.email_changed', $account, ['by' => 'staff', 'staff' => $user->id]);
        }

        StudentProfile::save($student, $data);

        if ($request->hasFile('photo')) {
            $media->storeStaffPhoto($account, $request->file('photo'));
        } elseif ($request->boolean('remove_photo')) {
            $media->removeStaffPhoto($account);
        }

        AuditLogger::log('student.updated', $student, array_keys($student->getChanges()));

        return back()->with('status', __('Saved.'));
    }

    /**
     * Owner only: the student can (not) log in any more. Nothing is deleted.
     */
    public function status(Request $request, Student $student): RedirectResponse
    {
        $this->ensureVisible($student);
        $active = $request->boolean('active');

        $student->user->forceFill(['status' => $active ? 'active' : 'inactive', 'remember_token' => null])->save();
        AuditLogger::log($active ? 'student.activated' : 'student.deactivated', $student);

        return back()->with('status', $active
            ? __(':name can log in again.', ['name' => $student->user->name])
            : __(':name can no longer log in. Nothing was deleted.', ['name' => $student->user->name]));
    }

    /**
     * Owner only: a one-time link to set a new password, to send on WhatsApp.
     */
    public function resetLink(Student $student, PasswordLinks $links): RedirectResponse
    {
        $this->ensureVisible($student);
        abort_unless($student->user->isActive(), 404);

        $link = $links->studentReset($student->user);
        AuditLogger::log('student.reset_link', $student);

        return back()->with('reset_link', $link);
    }

    private function ensureVisible(Student $student): User
    {
        $user = $this->user();

        abort_unless(Student::query()->visibleTo($user)->whereKey($student->getKey())->exists(), 404);

        return $user;
    }

    private function user(): User
    {
        /** @var User $user */
        $user = auth()->user();

        return $user;
    }
}
