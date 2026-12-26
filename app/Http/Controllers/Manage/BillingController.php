<?php

namespace App\Http\Controllers\Manage;

use App\Http\Controllers\Controller;
use App\Models\PlatformSetting;
use App\Services\Billing\Billing;
use App\Support\AuditLogger;
use App\Tenancy\CurrentTeacher;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Owner only: the plan, what it costs now, the bills and how to pay.
 * Open even when the site is locked.
 */
class BillingController extends Controller
{
    public function show(CurrentTeacher $current, Billing $billing): View
    {
        $site = $current->require();

        return view('manage.settings.billing', [
            'teacher' => $site,
            'monthly' => $billing->quote($site, 'monthly'),
            'yearly' => $billing->quote($site, 'yearly'),
            'invoices' => $site->invoices()->where('status', '!=', 'void')->latest('id')->get(),
            'pricing' => PlatformSetting::pricing(),
        ]);
    }

    /**
     * Monthly or yearly, for the next bill.
     */
    public function cycle(Request $request, CurrentTeacher $current): RedirectResponse
    {
        $data = $request->validate(['billing_cycle' => ['required', 'in:monthly,yearly']]);
        $site = $current->require();
        $site->forceFill(['billing_cycle' => $data['billing_cycle']])->save();

        // An unpaid bill follows the choice.
        $open = $site->invoices()->where('status', 'unpaid')->latest('id')->first();
        if ($open) {
            $quote = app(Billing::class)->quote($site);
            $to = $quote['cycle'] === 'yearly' ? $open->period_from->copy()->addYear()->subDay() : $open->period_from->copy()->addMonth()->subDay();
            $open->update(['cycle' => $quote['cycle'], 'base_amount' => $quote['base'], 'discount_percent' => $quote['discount'], 'amount' => $quote['amount'], 'period_to' => $to->toDateString()]);
        }

        AuditLogger::log('billing.cycle_chosen', $site, $data, $site->id);

        return redirect()->route('manage.billing')->with('status', $data['billing_cycle'] === 'yearly' ? __('You will pay yearly.') : __('You will pay monthly.'));
    }
}
