<?php

namespace App\Services\Reports;

use App\Enums\EnrolmentStatus;
use App\Models\Enrolment;
use App\Models\FeeReminder;
use App\Models\Lesson;
use App\Models\LessonView;
use App\Models\LiveAttendance;
use App\Models\Offering;
use App\Models\OfferingItem;
use App\Models\Payment;
use App\Models\PaymentLine;
use App\Models\User;
use App\Services\Students\MonthStatus;
use App\Support\Month;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * One class, one month: every student in it, with the fee, whether the
 * month is paid, live classes joined and recordings watched. For the class
 * Students page and its Excel / PDF.
 *
 * Phones only for staff who see contacts; payments only for staff who may
 * see them (an institute teacher: when Settings → Teachers allows it).
 */
class ClassMonthReport
{
    public const WAITING = 'waiting';

    /** What each status counts as in the summary and the filter. */
    public const GROUPS = [
        MonthStatus::PAID => 'paid', MonthStatus::MARKED => 'paid',
        MonthStatus::FREE => 'free', MonthStatus::FREE_CARD => 'free',
        self::WAITING => 'waiting',
        MonthStatus::GRACE => 'unpaid', MonthStatus::GRANT => 'unpaid', MonthStatus::UNPAID => 'unpaid',
    ];

    public function __construct(private MonthStatus $status) {}

    public static function canSeePayments(User $user): bool
    {
        return ! $user->isInstructor() || $user->seesClassPayments();
    }

    /**
     * Months to pick from: the class's first month (or first join) to next month, newest first, at most 24.
     *
     * @return list<string>
     */
    public function months(Offering $offering): array
    {
        $first = $offering->starts_on ? Month::of($offering->starts_on) : null;
        $joined = $offering->enrolments()->min('enrolled_at');
        $joined = $joined ? Month::of(CarbonImmutable::parse($joined)) : null;
        $from = collect([$first, $joined, Month::current()])->filter()->min();

        $months = [];
        for ($m = Month::next(Month::current()); $m >= $from && count($months) < 24; $m = Month::previous($m)) {
            $months[] = $m;
        }

        return $months;
    }

    /**
     * @return array{rows: Collection<int, array<string, mixed>>, summary: array<string, mixed>, live: int, lessons: int}
     */
    /**
     * $user null: everything (for reminders sent by the system).
     */
    public function build(Offering $offering, string $month, ?User $user, ?OfferingItem $item = null): array
    {
        $tz = config('nexora.display_timezone');
        $start = CarbonImmutable::createFromFormat('!Y-m', $month, $tz)->startOfMonth();
        $end = $start->endOfMonth();
        $seePhones = $user?->seesStudentContacts() ?? false;
        $seeMoney = $user === null || self::canSeePayments($user);

        // In the class that month: active now, and joined by its end.
        $enrolments = Enrolment::query()
            ->where('offering_id', $offering->id)
            ->where('status', EnrolmentStatus::Active)
            ->where(fn ($q) => $q->whereNull('enrolled_at')->orWhere('enrolled_at', '<=', $end->utc()))
            ->with(['student.user', 'feeOption', 'periods', 'overrides', 'offering'])
            ->get()
            ->sortBy(fn (Enrolment $e) => mb_strtolower((string) $e->student?->user?->name))
            ->values();

        $studentIds = $enrolments->pluck('student_id');

        // Live classes held that month (not cancelled, already started) and who joined.
        $sessions = $offering->isLive()
            ? $offering->liveSessions()->whereNull('cancelled_at')
                ->whereBetween('starts_at', [$start->utc(), min($end, CarbonImmutable::now($tz))->utc()])->pluck('id')
            : collect();
        $joined = $sessions->isEmpty() ? collect() : LiveAttendance::query()->whereIn('live_session_id', $sessions)
            ->whereIn('student_id', $studentIds)->selectRaw('student_id, count(*) as n')->groupBy('student_id')->pluck('n', 'student_id');

        // That month's recordings and who watched them.
        $lessonIds = Lesson::query()->where('offering_id', $offering->id)->where('is_published', true)
            ->when($offering->isClass(), fn ($q) => $q->where('month', $month))->pluck('id');
        $watched = $lessonIds->isEmpty() ? collect() : LessonView::query()->whereIn('lesson_id', $lessonIds)
            ->whereIn('student_id', $studentIds)->selectRaw('student_id, count(*) as n')->groupBy('student_id')->pluck('n', 'student_id');

        // Payments for this month: waiting slips, and receipts / amounts of paid ones.
        $lines = $seeMoney && $offering->isClass()
            ? PaymentLine::query()->where('kind', PaymentLine::CLASS_FEE)->where('offering_id', $offering->id)->whereIn('enrolment_id', $enrolments->pluck('id'))
                ->whereJsonContains('months', $month)->with('payment:id,status,receipt_no,method')->get()
            : collect();

        // One extra (seminar, tute): who paid it.
        $itemLines = $seeMoney && $item
            ? PaymentLine::query()->where('offering_item_id', $item->id)->with('payment:id,status,receipt_no,student_id')->get()
                ->filter(fn ($l) => in_array($l->payment?->status, [Payment::APPROVED, Payment::PENDING], true))
                ->keyBy(fn ($l) => $l->payment->student_id)
            : collect();

        // When each was last reminded of this month.
        $reminded = $seeMoney ? FeeReminder::query()->where('offering_id', $offering->id)->where('month', $month)
            ->whereIn('student_id', $studentIds)->selectRaw('student_id, max(sent_at) as at')->groupBy('student_id')->pluck('at', 'student_id') : collect();

        $rows = $enrolments->map(function (Enrolment $e) use ($reminded, $month, $seePhones, $seeMoney, $offering, $joined, $watched, $lines, $item, $itemLines) {
            $user = $e->student?->user;
            $status = null;
            $receipt = null;
            $paid = 0.0;

            if ($seeMoney && $offering->isClass()) {
                $status = $this->status->status($e, $month)['status'];
                $mine = $lines->where('enrolment_id', $e->id);
                $approved = $mine->first(fn (PaymentLine $l) => $l->payment?->status === Payment::APPROVED);

                if ($approved) {
                    $receipt = $approved->payment->receipt_no;
                    $paid = round((float) $approved->amount / max(1, count($approved->months)), 2);
                }
                if (self::GROUPS[$status] === 'unpaid' && $mine->contains(fn (PaymentLine $l) => $l->payment?->status === Payment::PENDING)) {
                    $status = self::WAITING;
                }
            }

            return [
                'enrolment' => $e,
                'student_id' => $e->student_id,
                'name' => $user?->name ?? '—',
                'code' => (string) $e->student?->student_code,
                'grade' => $e->student?->grade,
                'school' => $e->student?->school,
                'phone' => $seePhones ? $user?->phone : null,
                'fee' => $seeMoney ? $e->feeAmount() : null,
                'fee_name' => $e->feeOption?->name,
                'status' => $status,
                'group' => $status ? self::GROUPS[$status] : null,
                'receipt' => $receipt,
                'paid' => $paid,
                'live' => (int) ($joined[$e->student_id] ?? 0),
                'watched' => (int) ($watched[$e->student_id] ?? 0),
                'joined_on' => $e->enrolled_at,
                'admission' => $seeMoney ? $e->student?->admission : null,
                'reminded' => isset($reminded[$e->student_id]) ? CarbonImmutable::parse($reminded[$e->student_id], 'UTC') : null,
                'item' => $item ? match ($itemLines->get($e->student_id)?->payment?->status) {
                    Payment::APPROVED => 'paid', Payment::PENDING => 'waiting', default => 'unpaid',
                } : null,
                'item_receipt' => $item ? $itemLines->get($e->student_id)?->payment?->receipt_no : null,
            ];
        });

        $groups = $item ? $rows->countBy('item') : $rows->countBy('group');

        return [
            'rows' => $rows,
            'summary' => [
                'students' => $rows->count(),
                'paid' => $groups['paid'] ?? 0,
                'free' => $groups['free'] ?? 0,
                'waiting' => $groups['waiting'] ?? 0,
                'unpaid' => $groups['unpaid'] ?? 0,
                'collected' => $seeMoney ? ($item ? ($groups['paid'] ?? 0) * (float) $item->amount : $rows->sum('paid')) : null,
                'expected' => $seeMoney ? ($item ? $rows->count() * (float) $item->amount : $rows->where('group', '!=', 'free')->sum('fee')) : null,
            ],
            'live' => $sessions->count(),
            'lessons' => $lessonIds->count(),
        ];
    }

    public static function admissionLabel(?string $state): string
    {
        return match ($state) {
            'paid' => __('Paid'), 'waived' => __('Waived'), 'due' => __('Not paid'), default => '—',
        };
    }

    public static function statusLabel(?string $status): string
    {
        return match ($status) {
            MonthStatus::PAID => __('Paid'),
            MonthStatus::MARKED => __('Paid (marked)'),
            MonthStatus::FREE => __('Free month'),
            MonthStatus::FREE_CARD => __('Free card'),
            self::WAITING => __('Checking slip'),
            MonthStatus::GRACE => __('Not paid (grace days)'),
            MonthStatus::GRANT => __('Not paid (temporary access)'),
            MonthStatus::UNPAID => __('Not paid'),
            default => '—',
        };
    }
}
