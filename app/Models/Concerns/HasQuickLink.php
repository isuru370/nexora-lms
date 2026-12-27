<?php

namespace App\Models\Concerns;

use App\Models\Banner;
use App\Models\Offering;
use App\Models\Teacher;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A tap that opens a class, a page of the site or any link
 * (link_type, offering_id, page, url, button_text). Banners and announcements.
 */
trait HasQuickLink
{
    /**
     * The class the button opens.
     *
     * @return BelongsTo<Offering, $this>
     */
    public function offering(): BelongsTo
    {
        return $this->belongsTo(Offering::class);
    }

    /**
     * Where a tap goes, or null. The class must still be published.
     */
    public function href(Teacher $site): ?string
    {
        return match ($this->link_type) {
            'class' => $this->offering?->is_published ? route('tenant.offerings.show', $this->offering) : null,
            'page' => match ($this->page) {
                'all-classes' => route('tenant.home').'#classes',
                'my-classes' => route('student.classes'),
                'live' => route('student.live'),
                'pay' => route('student.pay'),
                'whatsapp' => $site->whatsapp ? 'https://wa.me/'.ltrim($site->whatsapp, '+') : null,
                default => null,
            },
            'url' => $this->url ?: null,
            default => null,
        };
    }

    public function opensOutside(): bool
    {
        return $this->link_type === 'url' || ($this->link_type === 'page' && $this->page === 'whatsapp');
    }

    /**
     * Short text for staff lists, e.g. "Class: Chemistry 2027".
     */
    public function linkLabel(): string
    {
        return match ($this->link_type) {
            'class' => __('Class: :title', ['title' => $this->offering?->title ?? '—']),
            'page' => Banner::pageLabels()[$this->page] ?? '—',
            'url' => $this->url ?? '—',
            default => __('No link'),
        };
    }
}
