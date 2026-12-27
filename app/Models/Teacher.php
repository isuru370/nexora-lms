<?php

namespace App\Models;

use App\Enums\Role;
use App\Enums\SiteKind;
use App\Enums\TeacherStatus;
use App\Support\Domains;
use App\Tenancy\CurrentTeacher;
use Database\Factories\TeacherFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * The tenant. Not scoped itself.
 */
#[Fillable([
    'slug', 'kind', 'display_name', 'subject_line', 'photo_path', 'bio', 'logo_path', 'brand_color', 'sidebar_color',
    'phone', 'whatsapp', 'status', 'trial_ends_on', 'features', 'custom_domain', 'zoom_mode', 'bank_accounts', 'payment_note', 'teacher_settings', 'admission_on', 'admission_fee', 'admission_note', 'remind_text', 'auto_remind', 'auto_remind_day', 'auto_remind_sms', 'nexora_url', 'nexora_key',
])]
#[Hidden(['zoom_account_id', 'zoom_client_id', 'zoom_client_secret', 'zoom_webhook_secret', 'nexora_key'])]
class Teacher extends Model
{
    /** @use HasFactory<TeacherFactory> */
    use HasFactory;

    /** How an institute's teachers use Zoom (see migration 000009). */
    public const ZOOM_MODES = ['shared', 'users', 'own'];

    /**
     * A teacher-only site has one account: always "users" (the owner).
     */
    public function zoomMode(): string
    {
        return $this->isInstitute() && in_array($this->zoom_mode, self::ZOOM_MODES, true) ? $this->zoom_mode : 'users';
    }

    protected function casts(): array
    {
        return [
            'kind' => SiteKind::class,
            'zoom_account_id' => 'encrypted',
            'zoom_client_id' => 'encrypted',
            'zoom_client_secret' => 'encrypted',
            'zoom_webhook_secret' => 'encrypted',
            'zoom_checked_at' => 'datetime',
            'status' => TeacherStatus::class,
            'trial_ends_on' => 'date',
            'paid_until' => 'date',
            'bank_accounts' => 'array',
            'teacher_settings' => 'array',
            'nexora_key' => 'encrypted',
            'admission_on' => 'boolean',
            'auto_remind' => 'boolean',
            'auto_remind_sms' => 'boolean',
            'auto_remind_day' => 'integer',
            'admission_fee' => 'decimal:2',
            'grace_ends_on' => 'date',
            'discount_until' => 'date',
            'price_override' => 'decimal:2',
            'discount_percent' => 'integer',
            'locked_at' => 'datetime',
            'terms_version' => 'integer',
            'terms_accepted_at' => 'datetime',
            'features' => 'array',
        ];
    }

    /**
     * @return HasMany<User, $this>
     */
    public function users(): HasMany
    {
        return $this->hasMany(User::class);
    }

    /**
     * The tenant owner (role = teacher).
     *
     * @return HasOne<User, $this>
     */
    public function owner(): HasOne
    {
        return $this->hasOne(User::class)->where('role', Role::Teacher->value);
    }

    /**
     * Teachers of an institute site (role = instructor).
     *
     * @return HasMany<User, $this>
     */
    public function instructors(): HasMany
    {
        return $this->hasMany(User::class)->where('role', Role::Instructor->value);
    }

    /**
     * @return HasMany<Banner, $this>
     */
    public function banners(): HasMany
    {
        return $this->hasMany(Banner::class);
    }

    public function isInstitute(): bool
    {
        return $this->kind === SiteKind::Institute;
    }

    /**
     * Rules the institute sets for its teachers (Settings → Teachers).
     */
    public const TEACHER_SETTINGS = ['see_payments', 'see_earnings'];

    /**
     * Students who join now pay an admission fee once.
     */
    public function asksAdmission(): bool
    {
        return $this->admission_on && (float) $this->admission_fee > 0;
    }

    public function teacherSetting(string $key): bool
    {
        return (bool) ($this->teacher_settings[$key] ?? false);
    }

    public function url(string $path = '/'): string
    {
        return Domains::tenantUrl($this->slug, $path);
    }

    public function photoUrl(): ?string
    {
        return $this->photo_path ? asset('storage/'.$this->photo_path) : null;
    }

    public function logoUrl(): ?string
    {
        return $this->logo_path ? asset('storage/'.$this->logo_path) : null;
    }

    public function brandColor(): string
    {
        return $this->brand_color ?: '#dc2626';
    }

    public function initials(): string
    {
        $words = preg_split('/\s+/', trim($this->display_name)) ?: [];
        $letters = array_map(fn (string $word) => mb_substr($word, 0, 1), array_slice($words, 0, 2));

        return mb_strtoupper(implode('', $letters));
    }

    /**
     * "Powered by NexoraLMS" on the site's login and home page: off unless
     * the Super Admin turns it on for this site.
     */
    /**
     * @return HasMany<Invoice, $this>
     */
    public function invoices(): HasMany
    {
        return $this->hasMany(Invoice::class);
    }

    public function isLocked(): bool
    {
        return $this->status === TeacherStatus::Locked;
    }

    public function isBlocked(): bool
    {
        return $this->isLocked() && filled($this->blocked_reason);
    }

    /**
     * The owner has agreed to the terms now in force (none published: yes).
     */
    public function agreedToTerms(): bool
    {
        $current = (int) PlatformSetting::terms()['version'];

        return $current === 0 || (int) $this->terms_version >= $current;
    }

    public function showsPoweredBy(): bool
    {
        return $this->hasFeature('powered_by');
    }

    public function hasFeature(string $feature): bool
    {
        return (bool) ($this->features[$feature] ?? false);
    }

    /**
     * See every tenant's rows inside the callback (Super Admin, platform jobs).
     *
     * @template T
     *
     * @param  callable(): T  $callback
     * @return T
     */
    public static function withoutTenancy(callable $callback): mixed
    {
        return app(CurrentTeacher::class)->withoutTenancy($callback);
    }
}
