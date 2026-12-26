<?php

namespace App\Http\Controllers\Manage;

use App\Http\Controllers\Controller;
use App\Http\Requests\Manage\UpdateSettingsRequest;
use App\Services\Teachers\TeacherMedia;
use App\Support\AuditLogger;
use App\Tenancy\CurrentTeacher;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

class SettingsController extends Controller
{
    /**
     * Settings are three pages: Profile, Banner & colour, Zoom.
     */
    public function edit(CurrentTeacher $current): View
    {
        return view('manage.settings.profile', ['teacher' => $current->require()]);
    }

    public function look(CurrentTeacher $current): View
    {
        return view('manage.settings.look', ['teacher' => $current->require()]);
    }

    public function zoom(CurrentTeacher $current): View
    {
        $site = $current->require();

        return view('manage.settings.zoom', [
            'teacher' => $site,
            'zoomTeachers' => $site->isInstitute() ? $site->instructors()->orderBy('name')->get() : collect(),
        ]);
    }

    public function update(UpdateSettingsRequest $request, CurrentTeacher $current, TeacherMedia $media): RedirectResponse
    {
        $teacher = $current->require();

        $teacher->update($request->safe()->only([
            'display_name', 'subject_line', 'bio', 'whatsapp', 'brand_color', 'sidebar_color', 'banner_link',
        ]));

        if ($request->hasFile('photo')) {
            $media->storePhoto($teacher, $request->file('photo'));
        } elseif ($request->boolean('remove_photo')) {
            $media->removePhoto($teacher);
        }

        if ($request->hasFile('logo')) {
            $media->storeLogo($teacher, $request->file('logo'));
        } elseif ($request->boolean('remove_logo')) {
            $media->removeLogo($teacher);
        }

        if ($request->hasFile('banner')) {
            $media->storeBanner($teacher, $request->file('banner'));
        } elseif ($request->boolean('remove_banner')) {
            $media->removeBanner($teacher);
        }

        AuditLogger::log('teacher.settings_updated', $teacher, array_keys($teacher->getChanges()));

        return redirect()->route($request->input('section') === 'look' ? 'manage.settings.look' : 'manage.settings')
            ->with('status', __('Settings saved.'));
    }
}
