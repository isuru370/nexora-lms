<?php

namespace App\Http\Controllers\Manage;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\Zoom\ZoomCredentials;
use App\Services\Zoom\ZoomException;
use App\Services\Zoom\ZoomKeys;
use App\Tenancy\CurrentTeacher;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * An institute teacher's own Zoom account ("own" mode only): their own
 * Server-to-Server OAuth app keys. Meetings of their classes are then made
 * on their account.
 */
class MyZoomController extends Controller
{
    public function __construct(private ZoomKeys $keys) {}

    public function show(CurrentTeacher $current): View
    {
        $this->ensureOwnMode($current);

        return view('manage.my-zoom', [
            'member' => $this->user(),
            'siteHasKeys' => ZoomCredentials::for($current->require()) !== null,
        ]);
    }

    public function update(Request $request, CurrentTeacher $current): RedirectResponse
    {
        $this->ensureOwnMode($current);

        if ($request->boolean('remove')) {
            $this->keys->remove($this->user());

            return redirect()->route('manage.my-zoom')->with('status', __('Your Zoom keys were removed. Meetings already made stay on your Zoom account; new ones use the institute\'s account, or you paste links.'));
        }

        $this->keys->save($this->user(), $request->validate(ZoomKeys::rules()));

        return redirect()->route('manage.my-zoom')->with('status', __('Saved. Press Test connection to check the keys.'));
    }

    public function test(CurrentTeacher $current): RedirectResponse
    {
        $this->ensureOwnMode($current);
        $keys = ZoomCredentials::forUser($this->user());

        if ($keys === null) {
            return redirect()->route('manage.my-zoom')->withErrors(['zoom' => __('Add the three Zoom keys first.')]);
        }

        try {
            $me = $this->keys->test($this->user(), $keys);
        } catch (ZoomException $e) {
            return redirect()->route('manage.my-zoom')->withErrors(['zoom' => $e->getMessage()]);
        }

        return redirect()->route('manage.my-zoom')->with('status', __('Zoom works. Connected to :email.', ['email' => $me['email']]));
    }

    private function user(): User
    {
        /** @var User $user */
        $user = auth()->user();

        return $user;
    }

    private function ensureOwnMode(CurrentTeacher $current): void
    {
        abort_unless($current->require()->zoomMode() === 'own' && $this->user()->isInstructor(), 404);
    }
}
