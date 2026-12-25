<?php

namespace App\Http\Controllers\Manage;

use App\Http\Controllers\Controller;
use App\Models\Lesson;
use App\Models\Offering;
use App\Models\Student;
use App\Models\User;
use App\Tenancy\CurrentTeacher;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function __invoke(CurrentTeacher $current): View
    {
        $teacher = $current->require();
        /** @var User $user */
        $user = auth()->user();

        // An institute teacher sees numbers for their own classes only.
        $offerings = Offering::query()->manageableBy($user);
        $students = Student::query()->when($user->isInstructor(), fn ($query) => $query
            ->whereHas('enrolments', fn ($query) => $query->whereIn('offering_id', (clone $offerings)->select('id'))));

        return view('manage.dashboard', [
            'teacher' => $teacher,
            'studentsCount' => (clone $students)->count(),
            'classesCount' => (clone $offerings)->count(),
            'lessonsCount' => Lesson::query()->whereIn('offering_id', (clone $offerings)->select('id'))->count(),
            'latestStudents' => (clone $students)->with('user')->latest()->limit(5)->get(),
            'trialDaysLeft' => $teacher->trial_ends_on
                ? max(0, (int) now(config('nexora.display_timezone'))->startOfDay()->diffInDays($teacher->trial_ends_on, false))
                : null,
        ]);
    }
}
