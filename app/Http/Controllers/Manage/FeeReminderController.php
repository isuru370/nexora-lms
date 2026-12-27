<?php

namespace App\Http\Controllers\Manage;

use App\Http\Controllers\Controller;
use App\Models\Offering;
use App\Models\User;
use App\Services\Reminders\FeeReminders;
use App\Support\Month;
use App\Tenancy\CurrentTeacher;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * The owner / an assistant reminds unpaid students of a class month, from
 * the class's Students list.
 */
class FeeReminderController extends Controller
{
    public function store(Request $request, Offering $offering, FeeReminders $reminders, CurrentTeacher $current): RedirectResponse
    {
        $data = $request->validate([
            'month' => ['required', 'regex:/^\d{4}-(0[1-9]|1[0-2])$/'],
            'students' => ['required', 'array', 'min:1', 'max:2000'],
            'students.*' => ['integer'],
            'text' => ['required', 'string', 'max:300'],
            'in_app' => ['nullable', 'boolean'],
            'sms' => ['nullable', 'boolean'],
        ], ['students.required' => __('Tick the students to remind.')]);

        if (! $request->boolean('in_app') && ! $request->boolean('sms')) {
            return back()->withErrors(['remind' => __('Pick the app, SMS, or both.')]);
        }

        /** @var User $user */
        $user = $request->user();
        $result = $reminders->send($current->require(), $offering, $data['month'], array_map('intval', $data['students']),
            $data['text'], $request->boolean('in_app'), $request->boolean('sms'), $user);

        return redirect()->route('manage.classes.students', [$offering, 'month' => $data['month'], 'status' => 'unpaid'])
            ->with('status', trim(__('Reminded :n students for :month.', ['n' => $result['sent'], 'month' => Month::label($data['month'])])
                .($result['sms'] ? ' '.__(':n SMS.', ['n' => $result['sms']]) : '')
                .($result['skipped'] ? ' '.__(':n skipped (paid, waiting, or already reminded today).', ['n' => $result['skipped']]) : '')));
    }
}
