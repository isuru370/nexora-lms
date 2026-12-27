<?php

namespace App\Http\Controllers\Manage;

use App\Http\Controllers\Controller;
use App\Models\ExpenseCategory;
use App\Models\IncomeType;
use App\Services\Reminders\FeeReminders;
use App\Support\AuditLogger;
use App\Tenancy\CurrentTeacher;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Owner: the bank accounts students pay into (up to 2), the admission fee,
 * and the kinds of other income taken at the office.
 */
class PaymentSettingsController extends Controller
{
    public function edit(CurrentTeacher $current): View
    {
        IncomeType::ensureDefaults();
        ExpenseCategory::ensureDefaults();

        return view('manage.settings.payments', [
            'teacher' => $current->require(),
            'incomeTypes' => IncomeType::query()->orderBy('sort')->orderBy('id')->get(),
            'expenseCategories' => ExpenseCategory::query()->orderBy('sort')->orderBy('id')->get(),
        ]);
    }

    public function update(Request $request, CurrentTeacher $current): RedirectResponse
    {
        $data = $request->validate([
            'accounts' => ['nullable', 'array', 'max:2'],
            'accounts.*.bank' => ['nullable', 'string', 'max:60'],
            'accounts.*.branch' => ['nullable', 'string', 'max:60'],
            'accounts.*.name' => ['nullable', 'string', 'max:100'],
            'accounts.*.number' => ['nullable', 'string', 'max:30'],
            'payment_note' => ['nullable', 'string', 'max:300'],
            'admission_on' => ['nullable', 'boolean'],
            'admission_fee' => ['nullable', 'required_if:admission_on,1', 'numeric', 'min:1', 'max:1000000'],
            'admission_note' => ['nullable', 'string', 'max:200'],
            'remind_text' => ['nullable', 'string', 'max:300'],
            'auto_remind' => ['nullable', 'boolean'],
            'auto_remind_day' => ['nullable', 'integer', 'between:1,28'],
            'auto_remind_sms' => ['nullable', 'boolean'],
            'categories' => ['nullable', 'array', 'max:30'],
            'categories.*.id' => ['nullable', 'integer'],
            'categories.*.name' => ['nullable', 'string', 'max:60'],
            'categories.*.is_active' => ['nullable', 'boolean'],
            'types' => ['nullable', 'array', 'max:20'],
            'types.*.id' => ['nullable', 'integer'],
            'types.*.name' => ['nullable', 'string', 'max:60'],
            'types.*.default_amount' => ['nullable', 'numeric', 'min:0', 'max:1000000'],
            'types.*.is_active' => ['nullable', 'boolean'],
        ], ['admission_fee.required_if' => __('Type the admission fee, or turn it off.')]);

        $accounts = collect($data['accounts'] ?? [])
            ->map(fn ($a) => array_map(fn ($v) => trim((string) $v), array_merge(['bank' => '', 'branch' => '', 'name' => '', 'number' => ''], $a)))
            ->filter(fn ($a) => $a['bank'] !== '' && $a['number'] !== '')
            ->values()->all();

        $site = $current->require();
        $site->forceFill([
            'bank_accounts' => $accounts ?: null, 'payment_note' => $data['payment_note'] ?? null,
            'admission_on' => $request->boolean('admission_on'),
            'admission_fee' => $request->boolean('admission_on') ? $data['admission_fee'] : ($data['admission_fee'] ?? $site->admission_fee),
            'admission_note' => $data['admission_note'] ?? null,
            'remind_text' => filled($data['remind_text'] ?? null) && trim($data['remind_text']) !== FeeReminders::DEFAULT_TEXT ? trim($data['remind_text']) : null,
            'auto_remind' => $request->boolean('auto_remind'),
            'auto_remind_day' => $data['auto_remind_day'] ?? ($site->auto_remind_day ?? 5),
            'auto_remind_sms' => $request->boolean('auto_remind_sms'),
        ])->save();
        AuditLogger::log('settings.bank_accounts', $site, ['accounts' => count($accounts), 'admission' => $site->admission_on ? (float) $site->admission_fee : null]);

        // Kinds of other income: kept, renamed or turned off (never deleted: receipts use them).
        $existing = IncomeType::query()->get()->keyBy('id');
        foreach (array_values($data['types'] ?? []) as $i => $t) {
            $name = trim((string) ($t['name'] ?? ''));
            $type = filled($t['id'] ?? null) ? $existing->get((int) $t['id']) : null;
            if ($name === '' && ! $type) {
                continue;
            }
            $values = ['name' => $name !== '' ? $name : $type->name, 'default_amount' => filled($t['default_amount'] ?? null) ? $t['default_amount'] : null,
                'is_active' => filter_var($t['is_active'] ?? true, FILTER_VALIDATE_BOOL), 'sort' => $i];
            $type ? $type->update($values) : IncomeType::create($values);
        }

        // Expense kinds: kept, renamed or turned off (expenses use them).
        $cats = ExpenseCategory::query()->get()->keyBy('id');
        foreach (array_values($data['categories'] ?? []) as $i => $c) {
            $name = trim((string) ($c['name'] ?? ''));
            $cat = filled($c['id'] ?? null) ? $cats->get((int) $c['id']) : null;
            if ($name === '' && ! $cat) {
                continue;
            }
            $values = ['name' => $name !== '' ? $name : $cat->name, 'is_active' => filter_var($c['is_active'] ?? true, FILTER_VALIDATE_BOOL), 'sort' => $i];
            $cat ? $cat->update($values) : ExpenseCategory::create($values);
        }

        return redirect()->route('manage.settings.payments')->with('status', __('Bank details saved. Students see them when they pay.'));
    }
}
