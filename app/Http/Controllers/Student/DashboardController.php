<?php

namespace App\Http\Controllers\Student;

use App\Enums\Role;
use App\Http\Controllers\Controller;
use App\Models\Banner;
use App\Models\Enrolment;
use App\Models\LessonView;
use App\Models\Offering;
use App\Models\User;
use App\Services\Access\AccessService;
use App\Services\Announcements\Announcements;
use App\Services\Payments\Payments;
use App\Support\CurrentStudent;
use App\Tenancy\CurrentTeacher;
use Illuminate\Http\Request;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function __invoke(Request $request): View
    {
        $student = CurrentStudent::get();

        $enrolments = Enrolment::query()
            ->where('student_id', $student?->id)
            ->whereHas('offering')
            ->with('offering.instructor')
            ->latest('enrolled_at')
            ->get();

        $site = app(CurrentTeacher::class)->require();

        return view('student.dashboard', [
            'site' => $site,
            'banners' => Banner::query()->showing()->ordered()->with('offering')->get(),
            // Pinned first, then the newest: up to 3.
            // The admission fee, while it is not paid.
            'admission' => $student && $site->asksAdmission() && in_array($state = app(Payments::class)->admissionState($student), ['due', 'waiting'], true)
                ? ['state' => $state, 'fee' => (float) $site->admission_fee] : null,
            'news' => $news = $student ? app(Announcements::class)->feed($student)->with('offering')->limit(3)->get() : collect(),
            'newsRead' => $student ? app(Announcements::class)->readIds($student, $news->pluck('id')) : [],
            // Institute teachers with a published class, for the teachers row.
            'instructors' => $site->isInstitute()
                ? User::query()->where('teacher_id', $site->id)->where('role', Role::Instructor->value)->where('status', 'active')
                    ->where('show_on_site', true)->whereHas('taughtOfferings', fn ($q) => $q->where('is_published', true))
                    ->orderBy('name')->get()
                : collect(),
            'live' => LiveController::upcoming(app(AccessService::class), 2),
            'user' => $request->user(),
            'student' => $student,
            'enrolments' => $enrolments->take(6),
            'available' => Offering::query()->published()->with('instructor')
                ->whereNotIn('id', $enrolments->pluck('offering_id'))
                ->orderBy('subject')->orderBy('sort')
                ->get(),
            // Links only; the lesson page re-checks access when opened.
            'recent' => LessonView::query()
                ->where('student_id', $student?->id)
                ->whereHas('lesson', fn ($q) => $q->where('is_published', true))
                ->with('lesson.offering')
                ->latest('last_viewed_at')
                ->limit(3)
                ->get(),
        ]);
    }
}
