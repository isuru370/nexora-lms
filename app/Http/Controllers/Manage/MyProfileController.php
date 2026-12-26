<?php

namespace App\Http\Controllers\Manage;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\Teachers\TeacherMedia;
use App\Support\AuditLogger;
use App\Support\TeacherProfile;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * An institute teacher's own page on the site: photo, subjects, short and
 * long description, banner, links. Name, login and "show on the site"
 * stay with the admin.
 */
class MyProfileController extends Controller
{
    public function edit(): View
    {
        return view('manage.my-profile', ['member' => $this->user()]);
    }

    public function update(Request $request, TeacherMedia $media): RedirectResponse
    {
        $user = $this->user();

        $data = $request->validate([
            'subject_line' => ['nullable', 'string', 'max:150'],
            'bio' => ['nullable', 'string', 'max:300'],
            'photo' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048', 'dimensions:min_width=128,min_height=128'],
            'remove_photo' => ['nullable', 'boolean'],
            ...TeacherProfile::rules(),
        ], TeacherProfile::messages());

        $user->update(['subject_line' => $data['subject_line'] ?? null, 'bio' => $data['bio'] ?? null]);

        if ($request->hasFile('photo')) {
            $media->storeStaffPhoto($user, $request->file('photo'));
        } elseif ($request->boolean('remove_photo')) {
            $media->removeStaffPhoto($user);
        }

        TeacherProfile::save($user, $request, $data, $media);
        AuditLogger::log('staff.profile_updated', $user, array_keys($user->getChanges()));

        return redirect()->route('manage.my-profile')->with('status', __('Your page is saved.'));
    }

    private function user(): User
    {
        /** @var User $user */
        $user = auth()->user();

        return $user;
    }
}
