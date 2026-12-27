<?php

namespace App\Models;

use App\Enums\Role;
use App\Tenancy\CurrentTeacher;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Str;

/**
 * Users are not globally scoped (Super Admins have no teacher). Tenant
 * isolation for login and sessions is done by TenantUserProvider.
 */
#[Fillable([
    'teacher_id', 'role', 'name', 'phone', 'email', 'zoom_email', 'password',
    'photo_path', 'subject_line', 'bio',
    'profile_slug', 'cover_path', 'qualifications', 'about', 'youtube_url', 'facebook_url', 'show_on_site',
    'permissions', 'status', 'last_login_at', 'nexora_teacher_id', 'nexora_active', 'nexora_synced_at',
])]
#[Hidden(['password', 'remember_token', 'zoom_account_id', 'zoom_client_id', 'zoom_client_secret', 'zoom_webhook_secret'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable, SoftDeletes;

    protected function casts(): array
    {
        return [
            'nexora_active' => 'boolean',
            'nexora_synced_at' => 'datetime',
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'teacher_id' => 'integer',
            'role' => Role::class,
            'permissions' => 'array',
            'last_login_at' => 'datetime',
            'zoom_account_id' => 'encrypted',
            'zoom_client_id' => 'encrypted',
            'zoom_client_secret' => 'encrypted',
            'zoom_webhook_secret' => 'encrypted',
            'zoom_checked_at' => 'datetime',
            'show_on_site' => 'boolean',
        ];
    }

    protected static function booted(): void
    {
        // Every institute teacher has a page address on their site.
        static::saving(function (User $user) {
            if ($user->role === Role::Instructor && ! $user->profile_slug && $user->teacher_id) {
                $user->profile_slug = self::freeProfileSlug($user->teacher_id, $user->name, $user->id);
            }
        });
    }

    public static function freeProfileSlug(int $siteId, string $name, ?int $ignore = null): string
    {
        $base = Str::slug($name) ?: 'teacher';
        $slug = $base;

        for ($n = 2; self::query()->where('teacher_id', $siteId)->where('profile_slug', $slug)->when($ignore, fn ($q) => $q->whereKeyNot($ignore))->exists(); $n++) {
            $slug = $base.'-'.$n;
        }

        return $slug;
    }

    /**
     * The teacher's public page on the site, if it is shown.
     */
    public function profileUrl(): ?string
    {
        return $this->role === Role::Instructor && $this->profile_slug && $this->show_on_site && $this->isActive()
            ? route('tenant.teachers.show', $this->profile_slug)
            : null;
    }

    public function coverUrl(): ?string
    {
        return $this->cover_path ? asset('storage/'.$this->cover_path) : null;
    }

    /**
     * @return BelongsTo<Teacher, $this>
     */
    public function teacher(): BelongsTo
    {
        return $this->belongsTo(Teacher::class);
    }

    /**
     * @return HasOne<Student, $this>
     */
    public function student(): HasOne
    {
        return $this->hasOne(Student::class);
    }

    public function hasRole(Role ...$roles): bool
    {
        return in_array($this->role, $roles, true);
    }

    public function isActive(): bool
    {
        return $this->status === 'active';
    }

    /**
     * What the owner can let other panel users do. Keys are stored in
     * users.permissions; the owner can always do everything.
     *
     *  lessons   classes and lessons (an institute teacher: only their own classes)
     *  students  the Students page: free months, temporary access, block
     *            (an institute teacher: only students of their own classes)
     *  payments  check and approve fee payments (Phase 3)
     */
    public const PERMISSIONS = ['lessons', 'students', 'payments', 'announcements', 'reports'];

    /**
     * Institute teachers do not see students' (or parents') mobile numbers
     * and emails; the owner and assistants do.
     */
    public function seesStudentContacts(): bool
    {
        return ! $this->isInstructor();
    }

    /**
     * Permission flags. The owner (and the Super Admin) can do everything.
     */
    public function hasPermission(string $permission): bool
    {
        if ($this->role === Role::Teacher || $this->role === Role::SuperAdmin) {
            return true;
        }

        return (bool) ($this->permissions[$permission] ?? false);
    }

    /**
     * The site owner: the teacher of a teacher site, the admin of an institute.
     */
    public function isOwner(): bool
    {
        return $this->role === Role::Teacher;
    }

    /**
     * An institute teacher: sees and manages only their own classes.
     */
    public function isInstructor(): bool
    {
        return $this->role === Role::Instructor;
    }

    /**
     * An institute teacher may look at (not change) the payments of their
     * own classes when the institute turns it on in Settings → Teachers.
     */
    public function seesEarnings(): bool
    {
        $site = app(CurrentTeacher::class)->get();

        return $this->isInstructor() && $site !== null && $site->id === $this->teacher_id && $site->teacherSetting('see_earnings');
    }

    public function seesClassPayments(): bool
    {
        $site = app(CurrentTeacher::class)->get();

        return $this->isInstructor() && $site !== null && $site->id === $this->teacher_id && $site->teacherSetting('see_payments');
    }

    /**
     * The role as people on this site call it.
     */
    public function roleLabel(): string
    {
        if ($this->role === Role::Teacher && $this->teacher?->isInstitute()) {
            return __('Institute admin');
        }

        return $this->role->label();
    }

    /**
     * Classes this institute teacher runs.
     *
     * @return HasMany<Offering, $this>
     */
    public function taughtOfferings(): HasMany
    {
        return $this->hasMany(Offering::class, 'instructor_id');
    }

    public function photoUrl(): ?string
    {
        return $this->photo_path ? asset('storage/'.$this->photo_path) : null;
    }

    public function initials(): string
    {
        $words = preg_split('/\s+/', trim($this->name)) ?: [];
        $letters = array_map(fn (string $word) => mb_substr($word, 0, 1), array_slice($words, 0, 2));

        return mb_strtoupper(implode('', $letters));
    }
}
