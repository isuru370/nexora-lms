<?php

namespace App\Http\Controllers\Student;

use App\Http\Controllers\Controller;
use App\Models\Announcement;
use App\Services\Announcements\Announcements;
use App\Support\CurrentStudent;
use App\Tenancy\CurrentTeacher;
use Illuminate\View\View;

/**
 * The student's announcements: everyone's, their classes' and their own.
 * Opening the list marks what it shows as read.
 */
class AnnouncementController extends Controller
{
    public function __construct(private Announcements $announcements) {}

    public function index(CurrentTeacher $current): View
    {
        $student = CurrentStudent::get() ?? abort(403);
        $list = $this->announcements->feed($student)->with('offering')->paginate(15);
        $ids = $list->getCollection()->pluck('id');
        $read = $this->announcements->readIds($student, $ids);
        $this->announcements->markRead($student, $ids);

        return view('student.announcements', ['announcements' => $list, 'read' => $read, 'site' => $current->require()]);
    }

    public function show(Announcement $announcement, CurrentTeacher $current): View
    {
        $student = CurrentStudent::get() ?? abort(403);
        abort_unless($this->announcements->feed($student)->whereKey($announcement->id)->exists(), 404);
        $this->announcements->markRead($student, [$announcement->id]);

        return view('student.announcement', ['a' => $announcement->load('offering'), 'site' => $current->require()]);
    }
}
