<?php

namespace App\Http\Controllers\Manage;

use App\Enums\Role;
use App\Http\Controllers\Controller;
use App\Http\Requests\Manage\StaffRequest;
use App\Models\User;
use App\Services\Staff\AddStaffMember;
use App\Services\Staff\StaffResult;
use App\Services\Teachers\TeacherMedia;
use App\Support\AuditLogger;
use App\Support\Phone;
use App\Support\TeacherProfile;
use App\Tenancy\CurrentTeacher;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Owner only: the teachers (institute sites) and assistants of this site.
 * {staff} is resolved inside the current site only (see routes/web.php).
 */
class StaffController extends Controller
{
    public function __construct(private CurrentTeacher $current) {}

    public function index(): View
    {
        $site = $this->current->require();

        $staff = User::query()
            ->where('teacher_id', $site->getKey())
            ->whereIn('role', [Role::Instructor->value, Role::Assistant->value])
            ->withCount('taughtOfferings')
            ->orderByRaw('status = ? desc', ['active'])
            ->orderBy('role')
            ->orderBy('name')
            ->get();

        return view('manage.staff.index', [
            'site' => $site,
            'teachers' => $staff->where('role', Role::Instructor),
            'assistants' => $staff->where('role', Role::Assistant),
        ]);
    }

    public function create(Request $request): View
    {
        $site = $this->current->require();
        $role = $request->query('role') === Role::Assistant->value || ! $site->isInstitute()
            ? Role::Assistant
            : Role::Instructor;

        return view('manage.staff.form', [
            'site' => $site,
            'member' => new User([
                'role' => $role,
                'permissions' => ['lessons' => true, 'students' => true, 'payments' => false, 'announcements' => true],
            ]),
        ]);
    }

    public function store(StaffRequest $request, AddStaffMember $add): RedirectResponse
    {
        $result = $add->handle($this->current->require(), [
            ...$request->safe()->only(['role', 'name', 'phone', 'email', 'subject_line', 'bio', 'zoom_email']),
            'permissions' => $request->permissions(),
            'photo' => $request->file('photo'),
        ]);

        if ($result->user->isInstructor()) {
            $result->user->update(['show_on_site' => $request->boolean('show_on_site', true)]);
            TeacherProfile::save($result->user, $request, $request->validated(), app(TeacherMedia::class));
        }

        return $this->afterInvite($result, __(':name was added.', ['name' => $result->user->name]));
    }

    public function edit(User $staff): View
    {
        return view('manage.staff.form', ['site' => $this->current->require(), 'member' => $staff]);
    }

    public function update(StaffRequest $request, User $staff, TeacherMedia $media): RedirectResponse
    {
        $staff->update([
            ...$request->safe()->only(['name', 'phone', 'email', 'subject_line', 'bio', 'zoom_email']),
            'permissions' => $request->permissions(),
        ]);

        if ($request->hasFile('photo')) {
            $media->storeStaffPhoto($staff, $request->file('photo'));
        } elseif ($request->boolean('remove_photo')) {
            $media->removeStaffPhoto($staff);
        }

        if ($staff->isInstructor()) {
            $staff->update(['show_on_site' => $request->boolean('show_on_site')]);
            TeacherProfile::save($staff, $request, $request->validated(), $media);
        }

        AuditLogger::log('staff.updated', $staff, array_keys($staff->getChanges()));

        return redirect()->route('manage.staff.index')->with('status', __('Saved.'));
    }

    public function invite(User $staff, AddStaffMember $add): RedirectResponse
    {
        abort_unless($staff->isActive(), 404);

        return $this->afterInvite($add->resend($this->current->require(), $staff), __('A new link is ready.'));
    }

    /**
     * Deactivate: cannot log in any more. Their classes stay; the admin
     * can give them to another teacher. Reactivate undoes it.
     */
    public function status(Request $request, User $staff): RedirectResponse
    {
        $active = $request->boolean('active');

        $staff->forceFill([
            'status' => $active ? 'active' : 'inactive',
            'remember_token' => null,
        ])->save();

        AuditLogger::log($active ? 'staff.activated' : 'staff.deactivated', $staff);

        return back()->with('status', $active
            ? __(':name can log in again.', ['name' => $staff->name])
            : __(':name can no longer log in. Their classes stay on the site.', ['name' => $staff->name]));
    }

    /**
     * For the add form: does this person already teach on NexoraLMS?
     */
    public function lookup(Request $request, AddStaffMember $add): JsonResponse
    {
        $email = strtolower(trim((string) $request->query('email')));
        $phone = Phone::normalize($request->query('phone')) ?? '';

        if ($email === '' && $phone === '') {
            return response()->json(['found' => false]);
        }

        $profile = $add->existingProfile($this->current->require(), $email ?: '-', $phone ?: '-');

        // Another institute's name is not shown: who teaches where is not ours to share.
        return response()->json($profile === null ? ['found' => false] : [
            'found' => true,
            'site' => $profile->ownSite ? $profile->siteName : null,
        ]);
    }

    private function afterInvite(StaffResult $result, string $message): RedirectResponse
    {
        $note = $result->emailed
            ? __('The login link was emailed to :email.', ['email' => $result->user->email])
            : __('The email could not be sent. Send the link below on WhatsApp instead.');

        if ($result->existing) {
            $note .= ' '.__('They already have an account on this system, so their profile was copied. Their classes, students and payments elsewhere are not shared here.');
        }

        return redirect()->route('manage.staff.index')
            ->with('status', $message.' '.$note)
            ->with('invite_link', ['name' => $result->user->name, 'link' => $result->link]);
    }
}
