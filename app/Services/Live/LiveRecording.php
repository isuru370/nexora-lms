<?php

namespace App\Services\Live;

use App\Enums\EnrolmentStatus;
use App\Enums\LessonVisibility;
use App\Models\Enrolment;
use App\Models\Lesson;
use App\Models\LiveSession;
use App\Services\Access\AccessService;
use App\Support\AuditLogger;
use App\Support\YouTube;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * The YouTube recording of a live class: a lesson of that month that only
 * the ticked students can watch (visibility "selected").
 */
class LiveRecording
{
    public function __construct(private AccessService $access) {}

    /**
     * Students of the class (active), and which of them are ticked: the
     * chosen ones if a recording exists, otherwise those whose month is
     * open (paid, free month, free card, temporary access).
     *
     * @return array{students: Collection<int, Enrolment>, ticked: list<int>}
     */
    public function audience(LiveSession $session): array
    {
        $enrolments = Enrolment::query()
            ->where('offering_id', $session->offering_id)
            ->where('status', EnrolmentStatus::Active->value)
            ->with(['student.user', 'periods', 'overrides', 'feeOption'])
            ->get()
            ->sortBy(fn (Enrolment $e) => $e->student?->user?->name)
            ->values();

        $ticked = $session->recording
            ? $session->recording->chosenStudents()->pluck('students.id')->map(fn ($id) => (int) $id)->all()
            : $enrolments->filter(fn (Enrolment $e) => $this->access->covers($e, $session->offering, $session->month()))
                ->pluck('student_id')->map(fn ($id) => (int) $id)->values()->all();

        return ['students' => $enrolments, 'ticked' => $ticked];
    }

    /**
     * @param  list<int>  $studentIds
     */
    public function save(LiveSession $session, string $video, ?string $title, array $studentIds): Lesson
    {
        $videoId = YouTube::parseId($video);

        if ($videoId === null) {
            throw ValidationException::withMessages(['video' => __('Paste a YouTube link (unlisted is best).')]);
        }

        // Only students of this class can be chosen.
        $allowed = Enrolment::query()->where('offering_id', $session->offering_id)
            ->whereIn('student_id', $studentIds)->pluck('student_id')->all();

        return DB::transaction(function () use ($session, $videoId, $title, $allowed): Lesson {
            $lesson = $session->recording ?? new Lesson([
                'offering_id' => $session->offering_id,
                'video_provider' => 'youtube',
                'visibility' => LessonVisibility::Selected,
                'is_published' => true,
                'published_at' => now(),
                'month' => $session->offering->isClass() ? $session->month() : null,
                'sort' => (int) Lesson::query()->where('offering_id', $session->offering_id)->max('sort') + 1,
            ]);

            $lesson->fill([
                'title' => $title ?: __(':class – :date', ['class' => $session->displayTitle(), 'date' => $session->local()->format('j M Y')]),
                'video_ref' => $videoId,
            ])->save();

            $lesson->chosenStudents()->sync($allowed);

            if ($session->lesson_id !== $lesson->id) {
                $session->update(['lesson_id' => $lesson->id]);
            }

            AuditLogger::log('live.recording_saved', $session, ['lesson' => $lesson->id, 'students' => count($allowed)]);

            return $lesson;
        });
    }
}
