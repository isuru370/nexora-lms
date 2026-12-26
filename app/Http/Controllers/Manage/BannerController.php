<?php

namespace App\Http\Controllers\Manage;

use App\Http\Controllers\Controller;
use App\Models\Banner;
use App\Models\Offering;
use App\Services\Teachers\TeacherMedia;
use App\Support\AuditLogger;
use App\Tenancy\CurrentTeacher;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Owner only: the students' home page slider (Settings -> Banner & colour).
 */
class BannerController extends Controller
{
    public function __construct(private TeacherMedia $media) {}

    public function create(): View|RedirectResponse
    {
        if (Banner::query()->count() >= Banner::MAX) {
            return $this->back()->withErrors(['banner' => __('You can have :max banners. Delete one first.', ['max' => Banner::MAX])]);
        }

        return view('manage.banners.form', ['banner' => new Banner(['link_type' => 'none', 'is_active' => true]), 'classes' => $this->classes()]);
    }

    public function store(Request $request, CurrentTeacher $current): RedirectResponse
    {
        if (Banner::query()->count() >= Banner::MAX) {
            return $this->back()->withErrors(['banner' => __('You can have :max banners. Delete one first.', ['max' => Banner::MAX])]);
        }

        $data = $this->validated($request, creating: true);
        $data['image_path'] = $this->media->storeBannerImage($current->require(), $request->file('image'));
        $data['sort'] = (int) Banner::query()->max('sort') + 1;

        $banner = Banner::create($data);
        AuditLogger::log('banner.created', $banner);

        return $this->back()->with('status', __('Banner added.'));
    }

    public function edit(Banner $banner): View
    {
        return view('manage.banners.form', ['banner' => $banner, 'classes' => $this->classes()]);
    }

    public function update(Request $request, Banner $banner, CurrentTeacher $current): RedirectResponse
    {
        $data = $this->validated($request, creating: false);

        if ($request->hasFile('image')) {
            $old = $banner->image_path;
            $data['image_path'] = $this->media->storeBannerImage($current->require(), $request->file('image'));
        }

        $banner->update($data);
        $this->media->deleteFile($old ?? null);
        AuditLogger::log('banner.updated', $banner, array_keys($banner->getChanges()));

        return $this->back()->with('status', __('Banner saved.'));
    }

    public function destroy(Banner $banner): RedirectResponse
    {
        $banner->delete();
        $this->media->deleteFile($banner->image_path);
        AuditLogger::log('banner.deleted', $banner);

        return $this->back()->with('status', __('Banner deleted.'));
    }

    /**
     * ↑ / ↓ in the list.
     */
    public function move(Request $request, Banner $banner): RedirectResponse
    {
        $up = $request->input('direction') === 'up';
        $list = Banner::query()->ordered()->get()->values();
        $i = $list->search(fn (Banner $b) => $b->is($banner));
        $j = $up ? $i - 1 : $i + 1;

        if ($i !== false && $j >= 0 && $j < $list->count()) {
            $swapped = $list->all();
            [$swapped[$i], $swapped[$j]] = [$swapped[$j], $swapped[$i]];
            foreach ($swapped as $n => $b) {
                $b->forceFill(['sort' => $n])->save();
            }
        }

        return $this->back();
    }

    public function toggle(Banner $banner): RedirectResponse
    {
        $banner->update(['is_active' => ! $banner->is_active]);

        return $this->back()->with('status', $banner->is_active ? __('Banner is on.') : __('Banner is off: students do not see it.'));
    }

    /**
     * @return array<string, mixed>
     */
    private function validated(Request $request, bool $creating): array
    {
        $data = $request->validate([
            'image' => [$creating ? 'required' : 'nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:4096', 'dimensions:min_width=800,min_height=200'],
            'link_type' => ['required', Rule::in(Banner::LINK_TYPES)],
            'offering_id' => ['exclude_unless:link_type,class', 'required', 'integer',
                Rule::exists('offerings', 'id')->where('teacher_id', app(CurrentTeacher::class)->id())],
            'page' => ['exclude_unless:link_type,page', 'required', Rule::in(Banner::PAGES)],
            'url' => ['exclude_unless:link_type,url', 'required', 'url:https,http', 'max:255'],
            'button_text' => ['nullable', 'string', 'max:30'],
            'starts_on' => ['nullable', 'date'],
            'ends_on' => ['nullable', 'date', 'after_or_equal:starts_on'],
            'is_active' => ['nullable', 'boolean'],
        ], [
            'image.dimensions' => __('The banner must be at least 800 × 200 pixels (1600 × 500 is best).'),
            'offering_id.required' => __('Pick the class.'),
            'page.required' => __('Pick the page.'),
            'url.required' => __('Paste the link.'),
        ]);

        // Only the chosen kind of link is kept.
        return [
            'link_type' => $data['link_type'],
            'offering_id' => $data['offering_id'] ?? null,
            'page' => $data['page'] ?? null,
            'url' => $data['url'] ?? null,
            'button_text' => $data['link_type'] === 'none' ? null : (trim((string) ($data['button_text'] ?? '')) ?: null),
            'starts_on' => $data['starts_on'] ?? null,
            'ends_on' => $data['ends_on'] ?? null,
            'is_active' => $request->boolean('is_active'),
        ];
    }

    private function classes()
    {
        return Offering::query()->orderBy('title')->get(['id', 'title', 'is_published']);
    }

    private function back(): RedirectResponse
    {
        return redirect()->route('manage.settings.look');
    }
}
