<?php

namespace App\Models;

use App\Enums\EnrolmentStatus;
use App\Models\Concerns\HasQuickLink;
use App\Support\Month;
use App\Tenancy\BelongsToTeacher;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A message to students: everyone, some classes or chosen students.
 * Optional picture and button (like a banner), pin, schedule, end date.
 */
#[Fillable(['teacher_id', 'author_id', 'audience', 'kind', 'title', 'body', 'image_path', 'link_type', 'offering_id', 'page', 'url',
    'button_text', 'is_pinned', 'publish_at', 'expires_on'])]
class Announcement extends Model
{
    use BelongsToTeacher, HasQuickLink;

    public const ALL = 'all';

    public const CLASSES = 'classes';

    public const STUDENTS = 'students';

    public const NEWS = 'news';

    /** A class fee reminder (one student): not in the staff list. */
    public const REMINDER = 'reminder';

    /** Students picked by hand, at most. */
    public const MAX_STUDENTS = 200;

    protected function casts(): array
    {
        return ['is_pinned' => 'boolean', 'publish_at' => 'datetime', 'expires_on' => 'date'];
    }

    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'author_id');
    }

    /**
     * @return BelongsToMany<Offering, $this>
     */
    public function classes(): BelongsToMany
    {
        return $this->belongsToMany(Offering::class, 'announcement_offering');
    }

    /**
     * @return BelongsToMany<Student, $this>
     */
    public function students(): BelongsToMany
    {
        return $this->belongsToMany(Student::class, 'announcement_student');
    }

    /**
     * @return HasMany<AnnouncementRead, $this>
     */
    public function reads(): HasMany
    {
        return $this->hasMany(AnnouncementRead::class);
    }

    /**
     * Out now and not ended (Sri Lanka date).
     */
    public function scopeLive(Builder $query): void
    {
        $query->where('publish_at', '<=', now())
            ->where(fn ($q) => $q->whereNull('expires_on')->orWhereDate('expires_on', '>=', Month::today()->toDateString()));
    }

    /**
     * What this student sees: everyone's, their active classes', and theirs.
     */
    public function scopeFor(Builder $query, Student $student): void
    {
        $classIds = Enrolment::query()->where('student_id', $student->id)->where('status', EnrolmentStatus::Active)->select('offering_id');

        $query->where(fn ($q) => $q->where('audience', self::ALL)
            ->orWhere(fn ($q) => $q->where('audience', self::CLASSES)->whereHas('classes', fn ($c) => $c->whereIn('offerings.id', $classIds)))
            ->orWhere(fn ($q) => $q->where('audience', self::STUDENTS)->whereHas('students', fn ($s) => $s->where('students.id', $student->id))));
    }

    public function scopeNewestFirst(Builder $query): void
    {
        $query->orderByDesc('is_pinned')->orderByDesc('publish_at')->orderByDesc('id');
    }

    public function imageUrl(): ?string
    {
        return $this->image_path ? asset('storage/'.$this->image_path) : null;
    }

    public function isScheduled(): bool
    {
        return $this->publish_at->isFuture();
    }

    public function isEnded(): bool
    {
        return $this->expires_on !== null && $this->expires_on->toDateString() < Month::today()->toDateString();
    }

    /**
     * "Everyone", "Chemistry, Physics", "3 students".
     */
    public function audienceLabel(): string
    {
        return match ($this->audience) {
            self::ALL => __('Every student'),
            self::CLASSES => $this->classes->pluck('title')->implode(', ') ?: '—',
            default => trans_choice(':count student|:count students', $this->students->count()),
        };
    }
}
