<?php

namespace App\Http\Controllers\Manage;

use App\Http\Controllers\Controller;
use App\Models\Teacher;
use App\Models\User;
use App\Services\Zoom\ZoomCredentials;
use App\Services\Zoom\ZoomException;
use App\Services\Zoom\ZoomKeys;
use App\Support\AuditLogger;
use App\Tenancy\CurrentTeacher;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Owner only: the site's Zoom keys (Server-to-Server OAuth app), and for an
 * institute how its teachers use Zoom (shared / users / own).
 */
class ZoomSettingsController extends Controller
{
    public function __construct(private ZoomKeys $keys) {}

    public function update(Request $request, CurrentTeacher $current): RedirectResponse
    {
        $site = $current->require();

        if ($request->boolean('remove')) {
            $this->keys->remove($site);

            return $this->back()->with('status', __('Zoom keys removed. Class days keep the links they have.'));
        }

        $data = $request->validate([
            ...ZoomKeys::rules(),
            'zoom_email' => ['nullable', 'email', 'max:150'],
            'zoom_mode' => ['nullable', Rule::in(Teacher::ZOOM_MODES)],
        ]);

        $this->keys->save($site, $data);

        if ($site->isInstitute() && ! empty($data['zoom_mode']) && $data['zoom_mode'] !== $site->zoom_mode) {
            $site->forceFill(['zoom_mode' => $data['zoom_mode']])->save();
            AuditLogger::log('zoom.mode_changed', $site, ['mode' => $data['zoom_mode']]);
        }

        if ($request->has('zoom_email')) {
            /** @var User $owner */
            $owner = $request->user();
            $owner->update(['zoom_email' => ($data['zoom_email'] ?? null) ? strtolower(trim($data['zoom_email'])) : null]);
        }

        return $this->back()->with('status', __('Zoom settings saved.').(ZoomKeys::has($site) && ! $site->zoom_checked_at ? ' '.__('Press Test connection to check the keys.') : ''));
    }

    public function test(CurrentTeacher $current): RedirectResponse
    {
        $site = $current->require();
        $keys = ZoomCredentials::for($site);

        if ($keys === null) {
            return $this->back()->withErrors(['zoom' => __('Add the three Zoom keys first.')]);
        }

        try {
            $me = $this->keys->test($site, $keys);
        } catch (ZoomException $e) {
            return $this->back()->withErrors(['zoom' => $e->getMessage()]);
        }

        return $this->back()
            ->with('status', __('Zoom works. Connected to :email.', ['email' => $me['email']]).($keys->fromEnv ? ' '.__('(Using the ZOOM_* keys from .env, on this computer only.)') : ''));
    }

    private function back(): RedirectResponse
    {
        return redirect()->route('manage.settings')->withFragment('zoom');
    }
}
