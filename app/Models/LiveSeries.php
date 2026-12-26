<?php

namespace App\Models;

use App\Tenancy\BelongsToTeacher;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A repeating live class schedule, e.g. every Friday 8.00 - 12.00 from
 * 20 Jan to 30 Nov. Its days are LiveSession rows.
 */
#[Fillable([
    'teacher_id', 'offering_id', 'starts_on', 'ends_on', 'weekdays', 'start_time', 'end_time',
    'title', 'zoom_join_url', 'zoom_meeting_id', 'zoom_passcode', 'created_by',
])]
#[Hidden(['zoom_join_url', 'zoom_passcode'])]
class LiveSeries extends Model
{
    use BelongsToTeacher;

    protected $table = 'live_series';

    protected function casts(): array
    {
        return [
            'starts_on' => 'date',
            'ends_on' => 'date',
            'weekdays' => 'array',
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
     * @return HasMany<LiveSession, $this>
     */
    public function sessions(): HasMany
    {
        return $this->hasMany(LiveSession::class);
    }

    public function weekdaysLabel(): string
    {
        $names = [1 => __('Mon'), 2 => __('Tue'), 3 => __('Wed'), 4 => __('Thu'), 5 => __('Fri'), 6 => __('Sat'), 7 => __('Sun')];

        return collect($this->weekdays)->sort()->map(fn ($d) => $names[(int) $d] ?? '')->implode(', ');
    }
}
