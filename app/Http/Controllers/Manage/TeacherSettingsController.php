<?php

namespace App\Http\Controllers\Manage;

use App\Http\Controllers\Controller;
use App\Models\Teacher;
use App\Support\AuditLogger;
use App\Tenancy\CurrentTeacher;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Owner of an institute: what its teachers may see and do. One switch per
 * rule, for every teacher of the site. New rules go in Teacher::TEACHER_SETTINGS.
 */
class TeacherSettingsController extends Controller
{
    public function edit(CurrentTeacher $current): View
    {
        $site = $current->require();
        abort_unless($site->isInstitute(), 404);

        return view('manage.settings.teachers', ['teacher' => $site]);
    }

    public function update(Request $request, CurrentTeacher $current): RedirectResponse
    {
        $site = $current->require();
        abort_unless($site->isInstitute(), 404);

        $data = $request->validate(collect(Teacher::TEACHER_SETTINGS)->mapWithKeys(fn ($k) => [$k => ['nullable', 'boolean']])->all());
        $settings = collect(Teacher::TEACHER_SETTINGS)->mapWithKeys(fn ($k) => [$k => (bool) ($data[$k] ?? false)])->all();

        $site->forceFill(['teacher_settings' => $settings])->save();
        AuditLogger::log('settings.teachers', $site, $settings);

        return redirect()->route('manage.settings.teachers')->with('status', __('Saved. It applies to every teacher.'));
    }
}
