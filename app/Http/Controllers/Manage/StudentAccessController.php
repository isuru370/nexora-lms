<?php

namespace App\Http\Controllers\Manage;

use App\Enums\EnrolmentStatus;
use App\Http\Controllers\Controller;
use App\Models\AccessOverride;
use App\Models\Enrolment;
use App\Models\Offering;
use App\Models\PaymentPeriod;
use App\Models\Student;
use App\Models\User;
use App\Support\AuditLogger;
use App\Support\Month;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Staff decisions for one student in one class. Each action checks that the
 * class is one this user manages (an institute teacher: their own) and is
 * written to the audit log.
 */
class StudentAccessController extends Controller
{
    /**
     * Add the student to a class (or bring them back).
     */
    public function enrol(Request $request, Student $student): RedirectResponse
    {
        $offering = Offering::query()->manageableBy($this->user())->findOrFail((int) $request->input('offering_id'));
        $this->ensureStudentVisible($student);

        $enrolment = Enrolment::query()->firstOrNew(['student_id' => $student->id, 'offering_id' => $offering->id]);
        $enrolment->fill(['status' => EnrolmentStatus::Active, 'enrolled_at' => $enrolment->enrolled_at ?? now()]);

        // A fee option of this class, chosen while adding (money: "payments" permission).
        $feeId = (int) $request->input('offering_fee_id');
        if ($feeId && $this->user()->hasPermission('payments') && $offering->fees()->whereKey($feeId)->exists()) {
            $enrolment->offering_fee_id = $feeId;
        }
        $enrolment->save();
        AuditLogger::log('enrolment.added_by_staff', $enrolment, ['offering' => $offering->title]);

        return back()->with('status', __(':name was added to :class.', ['name' => $student->user->name, 'class' => $offering->title]));
    }

    /**
     * Take the student out of the class (history stays), or bring them back.
     */
    public function status(Request $request, Enrolment $enrolment): RedirectResponse
    {
        $this->ensureManageable($enrolment);
        $active = $request->boolean('active');

        $enrolment->update(['status' => $active ? EnrolmentStatus::Active : EnrolmentStatus::Cancelled]);
        AuditLogger::log($active ? 'enrolment.reactivated' : 'enrolment.cancelled', $enrolment);

        return back()->with('status', $active ? __('Back in the class.') : __('Removed from the class. Their history stays.'));
    }

    /**
     * The fee this student pays in this class: the class fee or one of the
     * class's other fees (anyone with the "payments" permission; a teacher:
     * their own classes).
     */
    public function fee(Request $request, Enrolment $enrolment): RedirectResponse
    {
        $this->ensureManageable($enrolment);
        abort_unless($this->user()->hasPermission('payments'), 403);

        $data = $request->validate([
            'offering_fee_id' => ['nullable', 'integer', Rule::exists('offering_fees', 'id')->where('offering_id', $enrolment->offering_id)],
        ]);

        $enrolment->update(['offering_fee_id' => $data['offering_fee_id'] ?? null]);
        $enrolment->load('feeOption');
        AuditLogger::log('enrolment.fee_changed', $enrolment, [
            'fee' => $enrolment->feeOption?->name ?? 'class fee',
            'amount' => $enrolment->feeAmount(),
        ]);

        return back()->with('status', __('Fee changed to :fee.', [
            'fee' => $enrolment->feeOption?->label() ?? __('the class fee (:amount)', ['amount' => $enrolment->offering->feeLabel()]),
        ]));
    }

    /**
     * Give a month free (e.g. a student who cannot pay).
     */
    public function free(Request $request, Enrolment $enrolment): RedirectResponse
    {
        $this->ensureManageable($enrolment);
        abort_unless($enrolment->offering->isClass(), 404);

        $month = (string) $request->input('month');
        $allowed = [Month::current(), Month::next(Month::current())];
        for ($m = Month::current(), $i = 0; $i < 6; $i++) {
            $allowed[] = $m = Month::previous($m);
        }
        $request->validate(['month' => ['required', Rule::in($allowed)]]);

        $period = PaymentPeriod::query()->firstOrCreate(
            ['enrolment_id' => $enrolment->id, 'month' => $month],
            ['source' => PaymentPeriod::SOURCE_FREE, 'granted_by' => $this->user()->id],
        );

        if (! $period->wasRecentlyCreated) {
            return back()->withErrors(['month' => __(':month is already open for this student.', ['month' => Month::label($month)])]);
        }

        AuditLogger::log('period.free_given', $enrolment, ['month' => $month]);

        return back()->with('status', __(':month is now free for this student.', ['month' => Month::label($month)]));
    }

    /**
     * Take back a free month. Paid months are never removed here.
     */
    public function removeFree(Enrolment $enrolment, PaymentPeriod $period): RedirectResponse
    {
        $this->ensureManageable($enrolment);
        abort_unless($period->enrolment_id === $enrolment->id && $period->source === PaymentPeriod::SOURCE_FREE, 404);

        $period->delete();
        AuditLogger::log('period.free_removed', $enrolment, ['month' => $period->month]);

        return back()->with('status', __('The free month was taken back.'));
    }

    /**
     * Temporary access until a date (e.g. "pay by the 10th"), or a block.
     */
    public function override(Request $request, Enrolment $enrolment): RedirectResponse
    {
        $this->ensureManageable($enrolment);

        $data = $request->validate([
            'type' => ['required', Rule::in([AccessOverride::GRANT, AccessOverride::BLOCK])],
            'until' => [
                Rule::requiredIf($request->input('type') === AccessOverride::GRANT), 'nullable', 'date',
                'after_or_equal:'.Month::today()->toDateString(), 'before_or_equal:'.Month::today()->addDays(62)->toDateString(),
            ],
            'reason' => ['nullable', 'string', 'max:200'],
        ]);

        // One active decision of each kind at a time.
        $enrolment->overrides()->where('type', $data['type'])->whereNull('revoked_at')->update(['revoked_at' => now()]);

        $override = $enrolment->overrides()->create([
            'type' => $data['type'],
            'until' => $data['type'] === AccessOverride::GRANT ? $data['until'] : null,
            'reason' => $data['reason'] ?? null,
            'created_by' => $this->user()->id,
        ]);
        AuditLogger::log('override.'.$data['type'], $enrolment, ['until' => $override->until?->toDateString()]);

        return back()->with('status', $data['type'] === AccessOverride::GRANT
            ? __('Temporary access until :date.', ['date' => $override->until->toFormattedDateString()])
            : __('Blocked: this student cannot watch this class, even if paid.'));
    }

    public function revoke(Enrolment $enrolment, AccessOverride $override): RedirectResponse
    {
        $this->ensureManageable($enrolment);
        abort_unless($override->enrolment_id === $enrolment->id && $override->revoked_at === null, 404);

        $override->update(['revoked_at' => now()]);
        AuditLogger::log('override.revoked', $enrolment, ['type' => $override->type]);

        return back()->with('status', $override->type === AccessOverride::BLOCK ? __('Block removed.') : __('Temporary access removed.'));
    }

    private function ensureManageable(Enrolment $enrolment): void
    {
        $enrolment->loadMissing('offering');

        abort_unless($enrolment->offering && $enrolment->offering->isManageableBy($this->user()), 404);
    }

    private function ensureStudentVisible(Student $student): void
    {
        abort_unless(Student::query()->visibleTo($this->user())->whereKey($student->getKey())->exists()
            || ! $this->user()->isInstructor(), 404);
    }

    private function user(): User
    {
        /** @var User $user */
        $user = auth()->user();

        return $user;
    }
}
