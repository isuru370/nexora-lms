<?php

namespace App\Models;

use App\Models\Concerns\HasQuickLink;
use App\Support\Month;
use App\Tenancy\BelongsToTeacher;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * One slide of the students' home page slider (max 5 per site).
 */
#[Fillable(['teacher_id', 'image_path', 'link_type', 'offering_id', 'page', 'url', 'button_text', 'starts_on', 'ends_on', 'is_active', 'sort'])]
class Banner extends Model
{
    use BelongsToTeacher, HasQuickLink;

    public const MAX = 5;

    public const LINK_TYPES = ['none', 'class', 'page', 'url'];

    /** Quick places on the site a banner can open. */
    public const PAGES = ['all-classes', 'my-classes', 'live', 'pay', 'whatsapp'];

    protected function casts(): array
    {
        return ['starts_on' => 'date', 'ends_on' => 'date', 'is_active' => 'boolean', 'sort' => 'integer'];
    }

    public static function pageLabels(): array
    {
        return [
            'all-classes' => __('All classes (join a class)'),
            'my-classes' => __('My classes'),
            'live' => __('Live classes'),
            'pay' => __('Pay fees'),
            'whatsapp' => __('WhatsApp us'),
        ];
    }

    /**
     * On, and today is within its dates (Sri Lanka date).
     */
    public function scopeShowing(Builder $query): void
    {
        $today = Month::today()->toDateString();

        $query->where('is_active', true)
            ->where(fn ($q) => $q->whereNull('starts_on')->orWhereDate('starts_on', '<=', $today))
            ->where(fn ($q) => $q->whereNull('ends_on')->orWhereDate('ends_on', '>=', $today));
    }

    public function scopeOrdered(Builder $query): void
    {
        $query->orderBy('sort')->orderBy('id');
    }

    public function imageUrl(): string
    {
        return asset('storage/'.$this->image_path);
    }

    public function isShowingToday(): bool
    {
        $today = Month::today()->toDateString();

        return $this->is_active
            && ($this->starts_on === null || $this->starts_on->toDateString() <= $today)
            && ($this->ends_on === null || $this->ends_on->toDateString() >= $today);
    }
}
