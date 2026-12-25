<?php

namespace App\Models;

use App\Tenancy\BelongsToTeacher;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

#[Fillable([
    'teacher_id', 'user_id', 'student_code', 'school', 'grade', 'district', 'guardian_phone',
])]
class Student extends Model
{
    use BelongsToTeacher, SoftDeletes;

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Students a panel user may see: an institute teacher only students of
     * their own classes; the owner and assistants all of this site's.
     *
     * @param  Builder<Student>  $query
     */
    public function scopeVisibleTo(Builder $query, User $user): void
    {
        if ($user->isInstructor()) {
            $query->whereHas('enrolments', fn (Builder $q) => $q->whereIn(
                'offering_id',
                Offering::query()->manageableBy($user)->select('id'),
            ));
        }
    }

    /**
     * @return HasMany<Enrolment, $this>
     */
    public function enrolments(): HasMany
    {
        return $this->hasMany(Enrolment::class);
    }
}
