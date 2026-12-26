<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\PlatformSetting;
use App\Support\AuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Super Admin: pricing tiers, yearly discount, trial / grace days, bank
 * details, and the terms every site owner agrees to.
 */
class PlatformSettingsController extends Controller
{
    public function edit(): View
    {
        return view('admin.settings', ['pricing' => PlatformSetting::pricing(), 'terms' => PlatformSetting::terms()]);
    }

    public function pricing(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'tiers' => ['required', 'array', 'min:1', 'max:10'],
            'tiers.*.from' => ['required', 'integer', 'min:0', 'distinct'],
            'tiers.*.price' => ['required', 'numeric', 'min:0', 'max:10000000'],
            'yearly_discount' => ['required', 'integer', 'min:0', 'max:100'],
            'trial_days' => ['required', 'integer', 'min:0', 'max:365'],
            'grace_days' => ['required', 'integer', 'min:0', 'max:60'],
            'bank_details' => ['nullable', 'string', 'max:1000'],
        ], ['tiers.*.from.distinct' => __('Two tiers start at the same number.')]);

        $tiers = collect($data['tiers'])->map(fn ($t) => ['from' => (int) $t['from'], 'price' => (float) $t['price']])->sortBy('from')->values()->all();
        $tiers[0]['from'] = min(1, $tiers[0]['from']); // the first tier covers everyone below the next

        PlatformSetting::write('pricing', [...$data, 'tiers' => $tiers, 'bank_details' => $data['bank_details'] ?? '']);
        AuditLogger::log('platform.pricing_changed', null, ['tiers' => $tiers, 'yearly_discount' => $data['yearly_discount']]);

        return redirect()->route('admin.settings')->with('status', __('Pricing saved. New bills use it.'));
    }

    /**
     * Saving the text keeps the version; "publish as a new version" makes
     * every owner agree again at their next visit.
     */
    public function terms(Request $request): RedirectResponse
    {
        $data = $request->validate(['text' => ['required', 'string', 'max:30000'], 'publish' => ['nullable', 'boolean']]);
        $terms = PlatformSetting::terms();
        $publish = $request->boolean('publish') || (int) $terms['version'] === 0;

        PlatformSetting::write('terms', [
            'text' => $data['text'],
            'version' => $publish ? (int) $terms['version'] + 1 : (int) $terms['version'],
            'published_at' => $publish ? now()->toIso8601String() : $terms['published_at'],
        ]);
        AuditLogger::log('platform.terms_saved', null, ['published' => $publish]);

        return redirect()->route('admin.settings')->withFragment('terms')
            ->with('status', $publish ? __('Terms published. Every owner agrees at their next visit.') : __('Terms saved (same version).'));
    }
}
