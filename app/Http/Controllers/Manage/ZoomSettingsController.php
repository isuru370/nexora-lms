<?php

namespace App\Http\Controllers\Manage;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\Zoom\ZoomClient;
use App\Services\Zoom\ZoomCredentials;
use App\Services\Zoom\ZoomException;
use App\Support\AuditLogger;
use App\Tenancy\CurrentTeacher;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Owner only: the site's Zoom keys (Server-to-Server OAuth app), stored
 * encrypted and never shown again. A field left empty keeps the saved key.
 */
class ZoomSettingsController extends Controller
{
    public function update(Request $request, CurrentTeacher $current): RedirectResponse
    {
        $site = $current->require();

        if ($request->boolean('remove')) {
            $site->forceFill(['zoom_account_id' => null, 'zoom_client_id' => null, 'zoom_client_secret' => null, 'zoom_webhook_secret' => null, 'zoom_checked_at' => null])->save();
            AuditLogger::log('zoom.keys_removed', $site);

            return redirect()->route('manage.settings')->withFragment('zoom')->with('status', __('Zoom keys removed. Class days keep the links they have.'));
        }

        $data = $request->validate([
            'zoom_account_id' => ['nullable', 'string', 'max:100'],
            'zoom_client_id' => ['nullable', 'string', 'max:100'],
            'zoom_client_secret' => ['nullable', 'string', 'max:200'],
            'zoom_webhook_secret' => ['nullable', 'string', 'max:200'],
            'zoom_email' => ['nullable', 'email', 'max:150'],
        ]);

        $keys = collect($data)->only(['zoom_account_id', 'zoom_client_id', 'zoom_client_secret', 'zoom_webhook_secret'])
            ->map(fn ($v) => is_string($v) ? trim($v) : $v)->filter()->all();

        if ($keys !== []) {
            $site->forceFill([...$keys, 'zoom_checked_at' => null])->save();
        }

        if ($request->has('zoom_email')) {
            /** @var User $owner */
            $owner = $request->user();
            $owner->update(['zoom_email' => ($data['zoom_email'] ?? null) ? strtolower(trim($data['zoom_email'])) : null]);
        }

        AuditLogger::log('zoom.keys_saved', $site, array_keys($keys)); // names only, never values

        return redirect()->route('manage.settings')->withFragment('zoom')->with('status', __('Zoom settings saved. Press Test connection to check them.'));
    }

    public function test(CurrentTeacher $current, ZoomClient $zoom): RedirectResponse
    {
        $site = $current->require();
        $keys = ZoomCredentials::for($site);

        if ($keys === null) {
            return redirect()->route('manage.settings')->withFragment('zoom')->withErrors(['zoom' => __('Add the three Zoom keys first.')]);
        }

        try {
            $me = $zoom->me($keys);
        } catch (ZoomException $e) {
            return redirect()->route('manage.settings')->withFragment('zoom')->withErrors(['zoom' => $e->getMessage()]);
        }

        if (! $keys->fromEnv) {
            $site->forceFill(['zoom_checked_at' => now()])->save();
        }

        return redirect()->route('manage.settings')->withFragment('zoom')
            ->with('status', __('Zoom works. Connected to :email.', ['email' => $me['email']]).($keys->fromEnv ? ' '.__('(Using the ZOOM_* keys from .env, on this computer only.)') : ''));
    }
}
