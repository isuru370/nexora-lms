<?php

namespace App\Http\Controllers\Tenant;

use App\Enums\LessonVisibility;
use App\Enums\Role;
use App\Http\Controllers\Controller;
use App\Models\Lesson;
use App\Models\LiveSession;
use App\Models\Offering;
use App\Models\User;
use App\Tenancy\CurrentTeacher;
use Illuminate\View\View;

/**
 * An institute teacher's public page: /teachers/<slug>. Open to everyone,
 * logged in or not: banner, about, classes, free videos, next live days.
 * No contact details beyond the links the teacher chose to show.
 */
class InstructorController extends Controller
{
    public function show(string $slug, CurrentTeacher $current): View
    {
        $site = $current->require();

        $instructor = User::query()
            ->where('teacher_id', $site->id)->where('role', Role::Instructor->value)
            ->where('profile_slug', $slug)->where('show_on_site', true)->where('status', 'active')
            ->firstOrFail();

        $offerings = Offering::query()->published()->where('instructor_id', $instructor->id)
            ->with('instructor')->withCount(['lessons' => fn ($q) => $q->published()])
            ->orderBy('sort')->get();

        $freeVideos = Lesson::query()->published()
            ->where('visibility', LessonVisibility::Public->value)
            ->whereIn('offering_id', $offerings->modelKeys())
            ->with('offering')->latest('id')->limit(8)->get();

        $nextLive = LiveSession::query()->notCancelled()
            ->whereIn('offering_id', $offerings->modelKeys())
            ->where('ends_at', '>', now())->with('offering')
            ->orderBy('starts_at')->limit(3)->get();

        return view('tenant.instructor', compact('site', 'instructor', 'offerings', 'freeVideos', 'nextLive'));
    }
}
