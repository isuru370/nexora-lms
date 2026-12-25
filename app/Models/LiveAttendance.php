<?php

namespace App\Models;

use App\Tenancy\BelongsToTeacher;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A student joined a live class (pressed Join). One row per student and
 * class day; joins counts how many times.
 */
#[Fillable(['teacher_id', 'live_session_id', 'student_id', 'first_joined_at', 'last_joined_at', 'joins'])]
class LiveAttendance extends Model
{
    use BelongsToTeacher;

    protected function casts(): array
    {
        return [
            'first_joined_at' => 'immutable_datetime',
            'last_joined_at' => 'immutable_datetime',
            'joins' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<Student, $this>
     */
    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }

    /**
     * @return BelongsTo<LiveSession, $this>
     */
    public function session(): BelongsTo
    {
        return $this->belongsTo(LiveSession::class, 'live_session_id');
    }
}
