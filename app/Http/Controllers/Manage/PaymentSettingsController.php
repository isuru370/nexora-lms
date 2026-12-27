<?php

namespace App\Http\Controllers\Manage;

use App\Http\Controllers\Controller;
use App\Support\AuditLogger;
use App\Tenancy\CurrentTeacher;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Owner: the bank accounts students pay class fees into (up to 2).
 */
class PaymentSettingsController extends Controller
{
    public function edit(CurrentTeacher $current): View
    {
        return view('manage.settings.payments', ['teacher' => $current->require()]);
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
        ]);

        $accounts = collect($data['accounts'] ?? [])
            ->map(fn ($a) => array_map(fn ($v) => trim((string) $v), array_merge(['bank' => '', 'branch' => '', 'name' => '', 'number' => ''], $a)))
            ->filter(fn ($a) => $a['bank'] !== '' && $a['number'] !== '')
            ->values()->all();

        $site = $current->require();
        $site->forceFill(['bank_accounts' => $accounts ?: null, 'payment_note' => $data['payment_note'] ?? null])->save();
        AuditLogger::log('settings.bank_accounts', $site, ['accounts' => count($accounts)]);

        return redirect()->route('manage.settings.payments')->with('status', __('Bank details saved. Students see them when they pay.'));
    }
}
