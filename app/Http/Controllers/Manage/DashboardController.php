<?php

namespace App\Http\Controllers\Manage;

use App\Enums\EnrolmentStatus;
use App\Enums\TeacherStatus;
use App\Http\Controllers\Controller;
use App\Models\Enrolment;
use App\Models\IncomeSplit;
use App\Models\Lesson;
use App\Models\LiveSession;
use App\Models\Offering;
use App\Models\Payment;
use App\Models\PaymentLine;
use App\Models\PaymentPeriod;
use App\Models\Receipt;
use App\Models\Student;
use App\Models\Teacher;
use App\Models\User;
use App\Services\Money\MonthProfit;
use App\Support\Month;
use App\Tenancy\CurrentTeacher;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\View\View;

/**
 * The staff home page: what needs doing today, this month's numbers,
 * today's live classes, the classes, and what is new. Each part only for
 * those allowed to see it (money: "payments" / "reports"; an institute
 * teacher: their own classes, no money unless the institute allows it).
 */
class DashboardController extends Controller
{
    public function __invoke(CurrentTeacher $current, MonthProfit $profit): View
    {
        $site = $current->require();
        /** @var User $user */
        $user = auth()->user();
        $tz = config('nexora.display_timezone');
        $now = CarbonImmutable::now();
        $today = $now->setTimezone($tz);
        $month = Month::current();

        $offerings = Offering::query()->manageableBy($user);
        $offeringIds = (clone $offerings)->pluck('id');
        $students = Student::query()->when($user->isInstructor(), fn ($q) => $q
            ->whereHas('enrolments', fn ($e) => $e->whereIn('offering_id', $offeringIds)));

        $seeMoney = ! $user->isInstructor() && $user->hasPermission('payments');
        $seeReports = ! $user->isInstructor() && $user->hasPermission('reports');
        $seePaid = $seeMoney || $user->seesClassPayments(); // paid / not paid per class

        // This month's class fees: who should pay and who did.
        $fees = $this->monthFees($offeringIds, $month);

        // Money in this month and last.
        $thisMonth = $seeMoney ? $profit->for($month) : null;
        $lastMonth = $seeMoney ? $profit->for(Month::previous($month)) : null;
        $collectedBy = IncomeSplit::query()->valid()->where('month', $month)->whereIn('offering_id', $offeringIds)
            ->selectRaw('offering_id, sum(amount) as amount')->groupBy('offering_id')->pluck('amount', 'offering_id');

        $classes = (clone $offerings)->with('instructor:id,name')->withCount(['enrolments as students_count' => fn ($q) => $q->where('status', EnrolmentStatus::Active)])
            ->orderByDesc('students_count')->limit(8)->get()
            ->map(fn (Offering $o) => [
                'class' => $o,
                'students' => $o->students_count,
                'paid_pct' => $o->isClass() && ($fees['due'][$o->id] ?? 0) > 0 ? (int) round(($fees['paid'][$o->id] ?? 0) / $fees['due'][$o->id] * 100) : null,
                'collected' => (float) ($collectedBy[$o->id] ?? 0),
            ]);

        $todays = LiveSession::query()->whereIn('offering_id', $offeringIds)->notCancelled()
            ->whereBetween('starts_at', [$today->startOfDay()->utc(), $today->endOfDay()->utc()])
            ->with('offering.instructor:id,name')->orderBy('starts_at')->get();
        $next = $todays->isEmpty() ? LiveSession::query()->whereIn('offering_id', $offeringIds)->notCancelled()
            ->where('starts_at', '>', $today->endOfDay()->utc())->with('offering.instructor:id,name')->orderBy('starts_at')->first() : null;

        $attention = array_filter([
            'slips' => $seeMoney ? Payment::query()->pending()->count() : null,
            'unpaid' => $seePaid ? array_sum($fees['unpaid']) : null,
            'admission' => $seeMoney && $site->asksAdmission() ? Student::query()->where('admission', Student::ADMISSION_DUE)->count() : null,
            'recordings' => $user->hasPermission('lessons') ? LiveSession::query()->whereIn('offering_id', $offeringIds)->notCancelled()
                ->where('ends_at', '<=', $now)->whereNull('lesson_id')->whereHas('attendances')->count() : null,
        ], fn ($v) => $v !== null);

        $due = array_sum($fees['due']);

        return view('manage.dashboard', [
            'teacher' => $site,
            'user' => $user,
            'greeting' => match (true) {
                $today->hour < 12 => __('Good morning'), $today->hour < 17 => __('Good afternoon'), default => __('Good evening')
            },
            'today' => $today,
            'plan' => $user->isOwner() ? $this->plan($site, $today) : null,
            'attention' => $attention,
            'unpaidClass' => collect($fees['unpaid'])->filter()->sortDesc()->keys()->first(),
            'activeStudents' => (clone $students)->whereHas('enrolments', fn ($e) => $e->where('status', EnrolmentStatus::Active)
                ->when($user->isInstructor(), fn ($q) => $q->whereIn('offering_id', $offeringIds)))->count(),
            'newStudents' => (clone $students)->where('created_at', '>=', $today->startOfMonth()->utc())->count(),
            'collectionPct' => $seePaid && $due > 0 ? (int) round(array_sum($fees['paid']) / $due * 100) : null,
            'feesDue' => $due,
            'feesPaid' => array_sum($fees['paid']),
            'thisMonth' => $thisMonth,
            'change' => $thisMonth && $lastMonth && $lastMonth['total_income'] > 0
                ? (int) round(($thisMonth['total_income'] - $lastMonth['total_income']) / $lastMonth['total_income'] * 100) : null,
            'seeMoney' => $seeMoney,
            'seeReports' => $seeReports,
            'seePaid' => $seePaid,
            'trend' => $seeReports ? array_slice($profit->trend($month), -6) : [],
            'todays' => $todays,
            'next' => $next,
            'classes' => $classes,
            'classesCount' => (clone $offerings)->count(),
            'lessonsCount' => Lesson::query()->whereIn('offering_id', $offeringIds)->count(),
            'receipts' => $seeMoney ? Receipt::query()->with('payment.student.user')->latest('number')->limit(5)->get() : collect(),
            'latestStudents' => (clone $students)->with('user')->latest()->limit(5)->get(),
        ]);
    }

    /**
     * Per class, for this month: students who should pay (active, not free,
     * joined by then), who paid / got it free, and who has not (a slip
     * waiting does not count as not paid).
     *
     * @param  Collection<int, int>  $offeringIds
     * @return array{due: array<int, int>, paid: array<int, int>, unpaid: array<int, int>}
     */
    private function monthFees(Collection $offeringIds, string $month): array
    {
        $end = CarbonImmutable::createFromFormat('!Y-m', $month, config('nexora.display_timezone'))->endOfMonth()->utc();

        $enrolments = Enrolment::query()->whereIn('offering_id', $offeringIds)->where('status', EnrolmentStatus::Active)
            ->where(fn ($q) => $q->whereNull('enrolled_at')->orWhere('enrolled_at', '<=', $end))
            ->whereHas('offering', fn ($q) => $q->where('is_published', true))
            ->with(['offering', 'feeOption'])->get()
            ->filter(fn (Enrolment $e) => $e->offering->isClass() && ! $e->isFree()
                && ($e->offering->starts_on === null || Month::of($e->offering->starts_on) <= $month)
                && ($e->offering->ends_on === null || Month::of($e->offering->ends_on) >= $month));

        $ids = $enrolments->pluck('id');
        $paid = PaymentPeriod::query()->whereIn('enrolment_id', $ids)->where('month', $month)->pluck('enrolment_id')->flip();
        $waiting = PaymentLine::query()->where('kind', PaymentLine::CLASS_FEE)->whereIn('enrolment_id', $ids)->whereJsonContains('months', $month)
            ->whereHas('payment', fn ($q) => $q->pending())->pluck('enrolment_id')->flip();

        $out = ['due' => [], 'paid' => [], 'unpaid' => []];
        foreach ($enrolments as $e) {
            $id = $e->offering_id;
            $out['due'][$id] = ($out['due'][$id] ?? 0) + 1;
            $out['paid'][$id] = ($out['paid'][$id] ?? 0) + ($paid->has($e->id) ? 1 : 0);
            $out['unpaid'][$id] = ($out['unpaid'][$id] ?? 0) + (! $paid->has($e->id) && ! $waiting->has($e->id) ? 1 : 0);
        }

        return $out;
    }

    /**
     * @return array{text: string, tone: string}|null
     */
    private function plan(Teacher $site, CarbonImmutable $today): ?array
    {
        return match (true) {
            $site->status === TeacherStatus::Trial && $site->trial_ends_on !== null => [
                'text' => trans_choice('{0} Free trial ends today|{1} Free trial: 1 day left|[2,*] Free trial: :count days left',
                    $n = max(0, (int) $today->startOfDay()->diffInDays($site->trial_ends_on, false)), ['count' => $n]),
                'tone' => $n <= 3 ? 'amber' : 'accent',
            ],
            $site->paid_until !== null => ['text' => __('Paid until :date', ['date' => $site->paid_until->format('d M Y')]), 'tone' => 'green'],
            default => null,
        };
    }
}
