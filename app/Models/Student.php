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
    'date_of_birth', 'nic', 'address', 'whatsapp', 'guardian_name', 'guardian_relation', 'admission', 'admission_note',
])]
class Student extends Model
{
    use BelongsToTeacher, SoftDeletes;

    public const ADMISSION_DUE = 'due';

    public const ADMISSION_PAID = 'paid';

    public const ADMISSION_WAIVED = 'waived';

    public function owesAdmission(): bool
    {
        return $this->admission === self::ADMISSION_DUE;
    }

    /** Fields the "Complete your profile" card counts (the photo is on the user). */
    public const PROFILE_FIELDS = ['date_of_birth', 'address', 'district', 'school', 'grade', 'guardian_name', 'guardian_phone'];

    protected function casts(): array
    {
        return [
            'date_of_birth' => 'date',
            'nic' => 'encrypted',
            'address' => 'encrypted',
        ];
    }

    /**
     * How much of the profile is filled in, 0 to 100 (photo included).
     */
    public function profilePercent(): int
    {
        $fields = [...self::PROFILE_FIELDS];
        $filled = collect($fields)->filter(fn (string $f) => filled($this->getAttribute($f)))->count()
            + ($this->user?->photo_path ? 1 : 0);

        return (int) round($filled / (count($fields) + 1) * 100);
    }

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
