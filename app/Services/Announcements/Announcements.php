<?php

namespace App\Services\Announcements;

use App\Enums\EnrolmentStatus;
use App\Models\Announcement;
use App\Models\AnnouncementRead;
use App\Models\Enrolment;
use App\Models\Offering;
use App\Models\Student;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

/**
 * Who an announcement reaches, who may send / change it, and what each
 * student has read.
 *
 *   owner / assistant with "announcements": everyone, any classes, any students
 *   institute teacher with it: their own classes, or students of them
 */
class Announcements
{
    /**
     * Classes this person may send to.
     *
     * @return Builder<Offering>
     */
    public function classesFor(User $user): Builder
    {
        return Offering::query()->manageableBy($user)->orderBy('title');
    }

    /**
     * Students this person may pick by hand.
     *
     * @return Builder<Student>
     */
    public function studentsFor(User $user): Builder
    {
        return Student::query()->when($user->isInstructor(), fn ($q) => $q->whereHas('enrolments',
            fn ($e) => $e->where('status', EnrolmentStatus::Active)->whereIn('offering_id', $this->classesFor($user)->select('id'))));
    }

    public function canSendToEveryone(User $user): bool
    {
        return ! $user->isInstructor();
    }

    /**
     * Owner / assistants change any; a teacher only their own.
     */
    public function canChange(User $user, Announcement $announcement): bool
    {
        return ! $user->isInstructor() || (int) $announcement->author_id === (int) $user->id;
    }

    /**
     * The students it reaches now.
     *
     * @return Builder<Student>
     */
    public function reach(Announcement $announcement): Builder
    {
        return match ($announcement->audience) {
            Announcement::ALL => Student::query(),
            Announcement::CLASSES => Student::query()->whereIn('id', Enrolment::query()->where('status', EnrolmentStatus::Active)
                ->whereIn('offering_id', $announcement->classes()->select('offerings.id'))->select('student_id')),
            default => Student::query()->whereIn('id', $announcement->students()->select('students.id')),
        };
    }

    /**
     * @return array{reach: int, read: int}
     */
    public function stats(Announcement $announcement): array
    {
        return [
            'reach' => $this->reach($announcement)->count(),
            'read' => AnnouncementRead::query()->where('announcement_id', $announcement->id)
                ->whereIn('student_id', $this->reach($announcement)->select('id'))->count(),
        ];
    }

    /**
     * @return Builder<Announcement>
     */
    public function feed(Student $student): Builder
    {
        return Announcement::query()->live()->for($student)->newestFirst();
    }

    public function unreadCount(Student $student): int
    {
        return $this->feed($student)
            ->whereNotIn('id', AnnouncementRead::query()->where('student_id', $student->id)->select('announcement_id'))
            ->count();
    }

    /**
     * Ids of these the student has read.
     *
     * @param  iterable<int>  $ids
     * @return list<int>
     */
    public function readIds(Student $student, iterable $ids): array
    {
        return AnnouncementRead::query()->where('student_id', $student->id)->whereIn('announcement_id', collect($ids)->all())
            ->pluck('announcement_id')->map(fn ($id) => (int) $id)->all();
    }

    /**
     * @param  iterable<int>  $ids
     */
    public function markRead(Student $student, iterable $ids): void
    {
        $rows = collect($ids)->unique()->map(fn ($id) => ['announcement_id' => (int) $id, 'student_id' => $student->id, 'read_at' => now()])->values()->all();

        if ($rows !== []) {
            AnnouncementRead::query()->insertOrIgnore($rows);
        }
    }
}
