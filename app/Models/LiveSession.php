<?php

namespace App\Models;

use App\Tenancy\BelongsToTeacher;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * One live class day.
 *
 * Status (worked out, not stored):
 *  scheduled  not started, or started but nobody has joined yet
 *  ongoing    in its time and at least one student joined
 *  completed  its time is over (or Zoom said it ended) and someone joined
 *  cancelled  cancelled by staff, or its time is over and nobody joined
 */
#[Fillable([
    'teacher_id', 'offering_id', 'live_series_id', 'starts_at', 'ends_at', 'title',
    'zoom_join_url', 'zoom_meeting_id', 'zoom_passcode', 'zoom_managed', 'zoom_sync', 'zoom_error', 'edited_alone',
    'cancelled_at', 'cancel_reason', 'ended_at', 'lesson_id',
])]
#[Hidden(['zoom_join_url', 'zoom_passcode'])]
class LiveSession extends Model
{
    use BelongsToTeacher;

    public const SCHEDULED = 'scheduled';

    public const ONGOING = 'ongoing';

    public const COMPLETED = 'completed';

    public const CANCELLED = 'cancelled';

    /** The Join button works from this many minutes before the start. */
    public const JOIN_EARLY_MINUTES = 15;

    protected function casts(): array
    {
        return [
            'starts_at' => 'immutable_datetime',
            'ends_at' => 'immutable_datetime',
            'cancelled_at' => 'immutable_datetime',
            'ended_at' => 'immutable_datetime',
            'edited_alone' => 'boolean',
            'zoom_managed' => 'boolean',
            'zoom_join_url' => 'encrypted',
            'zoom_passcode' => 'encrypted',
        ];
    }

    /**
     * @return BelongsTo<Offering, $this>
     */
    public function offering(): BelongsTo
    {
        return $this->belongsTo(Offering::class);
    }

    /**
     * @return BelongsTo<LiveSeries, $this>
     */
    public function series(): BelongsTo
    {
        return $this->belongsTo(LiveSeries::class, 'live_series_id');
    }

    /**
     * @return BelongsTo<Lesson, $this>
     */
    public function recording(): BelongsTo
    {
        return $this->belongsTo(Lesson::class, 'lesson_id');
    }

    /**
     * @return HasMany<LiveAttendance, $this>
     */
    public function attendances(): HasMany
    {
        return $this->hasMany(LiveAttendance::class);
    }

    /**
     * @param  Builder<LiveSession>  $query
     */
    public function scopeNotCancelled(Builder $query): void
    {
        $query->whereNull('cancelled_at');
    }

    public function status(?CarbonImmutable $now = null): string
    {
        $now ??= CarbonImmutable::now();
        $joined = $this->attendances_count ?? $this->attendances()->count();

        if ($this->cancelled_at !== null) {
            return self::CANCELLED;
        }

        $over = $this->ended_at !== null || $now->greaterThanOrEqualTo($this->ends_at);

        if ($over) {
            return $joined > 0 ? self::COMPLETED : self::CANCELLED;
        }

        return $now->greaterThanOrEqualTo($this->starts_at) && $joined > 0 ? self::ONGOING : self::SCHEDULED;
    }

    /**
     * Between 15 minutes before the start and the end, not cancelled.
     */
    public function isJoinable(?CarbonImmutable $now = null): bool
    {
        $now ??= CarbonImmutable::now();

        return $this->cancelled_at === null
            && $this->ended_at === null
            && $now->greaterThanOrEqualTo($this->starts_at->subMinutes(self::JOIN_EARLY_MINUTES))
            && $now->lessThan($this->ends_at);
    }

    /**
     * The month the class falls in (Sri Lanka time), for fees and the recording.
     */
    public function month(): string
    {
        return $this->starts_at->setTimezone(config('nexora.display_timezone'))->format('Y-m');
    }

    public function local(string $column = 'starts_at'): CarbonImmutable
    {
        return $this->{$column}->setTimezone(config('nexora.display_timezone'));
    }

    public function timeLabel(): string
    {
        return $this->local()->format('D, j M Y').' · '.$this->local()->format('g.i A').' – '.$this->local('ends_at')->format('g.i A');
    }

    public function displayTitle(): string
    {
        return $this->title ?: ($this->offering?->title ?? __('Live class'));
    }
}
