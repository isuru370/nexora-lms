<?php

namespace App\Http\Controllers\Student;

use App\Enums\Role;
use App\Http\Controllers\Controller;
use App\Models\Enrolment;
use App\Models\Offering;
use App\Models\User;
use App\Support\CurrentStudent;
use App\Tenancy\CurrentTeacher;
use Illuminate\Http\Request;
use Illuminate\View\View;

class ClassesController extends Controller
{
    public function index(Request $request): View
    {
        $student = CurrentStudent::get();
        // From the dashboard's teachers row: only this teacher's classes.
        $teacher = $request->filled('teacher')
            ? User::query()->where('teacher_id', app(CurrentTeacher::class)->id())
                ->where('role', Role::Instructor->value)->where('status', 'active')
                ->find((int) $request->query('teacher'))
            : null;
        $byTeacher = fn ($q) => $teacher ? $q->where('instructor_id', $teacher->id) : $q;

        $enrolments = Enrolment::query()
            ->where('student_id', $student?->id)
            ->whereHas('offering', $byTeacher)
            ->with(['offering' => fn ($q) => $q->with('instructor')->withCount(['lessons' => fn ($l) => $l->where('is_published', true)])])
            ->latest('enrolled_at')
            ->get();

        $available = Offering::query()->published()->with('instructor')
            ->tap($byTeacher)
            ->whereNotIn('id', Enrolment::query()->where('student_id', $student?->id)->select('offering_id'))
            ->orderBy('subject')->orderBy('sort')
            ->get();

        return view('student.classes', compact('enrolments', 'available', 'teacher'));
    }
}
