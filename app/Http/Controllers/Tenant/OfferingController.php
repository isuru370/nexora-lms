<?php

namespace App\Http\Controllers\Tenant;

use App\Enums\EnrolmentStatus;
use App\Http\Controllers\Controller;
use App\Models\Announcement;
use App\Models\Enrolment;
use App\Models\Offering;
use App\Models\Payment;
use App\Models\PaymentPeriod;
use App\Services\Access\AccessService;
use App\Services\Announcements\Announcements;
use App\Services\Payments\Payments;
use App\Support\CurrentStudent;
use App\Support\Month;
use App\Tenancy\CurrentTeacher;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Public class page. Students also use it as "my lessons" for the class.
 * Lesson ids are linked only when AccessService allows; video ids never
 * appear on this page.
 */
class OfferingController extends Controller
{
    public function show(Request $request, Offering $offering, AccessService $access): View
    {
        abort_unless($offering->is_published, 404);

        $student = CurrentStudent::get();
        $enrolment = $access->enrolmentFor($student, $offering);

        $lessons = $offering->lessons()->published()->ordered()->get();
        $months = $offering->isClass() ? $lessons->pluck('month')->filter()->unique()->values() : collect();

        $month = $request->query('month');
        if ($offering->isClass() && ! $months->contains($month)) {
            $month = $months->contains(Month::current()) ? Month::current() : $months->first();
        }

        $shown = $offering->isClass() ? $lessons->where('month', $month)->values() : $lessons;

        return view('tenant.offering', [
            'offering' => $offering,
            'student' => $student,
            'enrolment' => $enrolment,
            'months' => $months,
            'month' => $month,
            'rows' => $shown->map(fn ($lesson) => [
                'lesson' => $lesson,
                'access' => $access->decide($enrolment, $lesson, $offering),
            ]),
            'lessonsCount' => $lessons->count(),
            'pay' => $this->payBox($enrolment, $offering),
            // This class's announcements, for a student in it.
            'news' => $student && $enrolment?->status === EnrolmentStatus::Active
                ? app(Announcements::class)->feed($student)->where('audience', Announcement::CLASSES)
                    ->whereHas('classes', fn ($q) => $q->where('offerings.id', $offering->id))->with('offering')->limit(3)->get()
                : collect(),
            'site' => app(CurrentTeacher::class)->require(),
        ]);
    }

    /**
     * The student's months and payments for this class: last month, this
     * month and the next two, each paid / free / waiting / to pay.
     *
     * @return array<string, mixed>|null
     */
    private function payBox(?Enrolment $enrolment, Offering $offering): ?array
    {
        if (! $enrolment || $enrolment->status !== EnrolmentStatus::Active || ! $offering->isClass() || $enrolment->isFree()) {
            return null;
        }

        $current = Month::current();
        $window = [Month::previous($current), $current, Month::next($current)];
        $periods = $enrolment->periods()->whereIn('month', $window)->pluck('source', 'month');
        $lines = $enrolment->paymentLines()->with('payment')->latest('id')->limit(5)->get();
        $waiting = $lines->filter(fn ($l) => $l->payment->status === Payment::PENDING)->pluck('months')->flatten()->all();

        return [
            'months' => collect($window)->mapWithKeys(fn (string $m) => [$m => match (true) {
                $periods->get($m) === PaymentPeriod::SOURCE_FREE => 'free',
                $periods->has($m) => 'paid',
                in_array($m, $waiting, true) => 'waiting',
                default => 'due',
            }]),
            'lines' => $lines,
            'canPay' => app(Payments::class)->payableMonths($enrolment) !== [],
            'fee' => $enrolment->feeAmount(),
        ];
    }
}
