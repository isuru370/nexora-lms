<?php

namespace App\Http\Controllers\Manage;

use App\Enums\EnrolmentStatus;
use App\Http\Controllers\Controller;
use App\Models\Enrolment;
use App\Models\Offering;
use App\Models\Student;
use App\Models\User;
use App\Services\Auth\PasswordLinks;
use App\Services\Students\MonthStatus;
use App\Support\AuditLogger;
use App\Support\Month;
use App\Support\Phone;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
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

    public function show(Student $student, MonthStatus $months): View
    {
        $user = $this->ensureVisible($student);
        $manageable = Offering::query()->manageableBy($user)->get();

        $enrolments = $student->enrolments()
            ->whereIn('offering_id', $manageable->pluck('id'))
            ->with(['offering.instructor', 'offering.fees', 'feeOption', 'periods', 'overrides' => fn ($q) => $q->latest('id')])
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
            'isOwner' => $user->isOwner(),
            'resetLink' => session('reset_link'),
        ]);
    }

    /**
     * Name, school and grade (owner and assistants). The mobile is not
     * changed here: it was checked with a code.
     */
    public function update(Request $request, Student $student): RedirectResponse
    {
        $user = $this->ensureVisible($student);
        abort_if($user->isInstructor(), 403);

        $data = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'school' => ['nullable', 'string', 'max:150'],
            'grade' => ['nullable', 'string', 'max:30'],
        ]);

        $student->user->update(['name' => $data['name']]);
        $student->update(['school' => $data['school'] ?? null, 'grade' => $data['grade'] ?? null]);
        AuditLogger::log('student.updated', $student, array_keys($data));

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
