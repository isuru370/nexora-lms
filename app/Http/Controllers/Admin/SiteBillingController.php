<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Teacher;
use App\Services\Billing\Billing;
use App\Support\AuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Super Admin: one site's plan: status, extend trial, paid, block,
 * its own price, its bills and history.
 */
class SiteBillingController extends Controller
{
    public function __construct(private Billing $billing) {}

    public function show(Teacher $teacher): View
    {
        return view('admin.teachers.show', [
            'site' => $teacher->load('owner'),
            'quote' => $this->billing->quote($teacher),
            'monthly' => $this->billing->quote($teacher, 'monthly'),
            'yearly' => $this->billing->quote($teacher, 'yearly'),
            'invoices' => $teacher->invoices()->latest('id')->get(),
            'history' => AuditLog::query()->where('teacher_id', $teacher->id)
                ->where(fn ($q) => $q->where('action', 'like', 'billing.%')->orWhere('action', 'like', 'terms.%')->orWhere('action', 'teacher.powered_by'))
                ->with('user')->latest('id')->limit(30)->get(),
        ]);
    }

    public function extendTrial(Request $request, Teacher $teacher): RedirectResponse
    {
        $data = $request->validate(['until' => ['required', 'date', 'after_or_equal:today']]);
        $this->billing->extendTrial($teacher, $data['until']);

        return back()->with('status', __('Trial extended to :date.', ['date' => $data['until']]));
    }

    public function paid(Request $request, Teacher $teacher): RedirectResponse
    {
        $data = $request->validate([
            'cycle' => ['required', 'in:monthly,yearly'],
            'amount' => ['required', 'numeric', 'min:0', 'max:10000000'],
            'ref' => ['nullable', 'string', 'max:100'],
            'note' => ['nullable', 'string', 'max:200'],
        ]);
        $invoice = $this->billing->markPaid($teacher, $data['cycle'], (float) $data['amount'], $data['ref'] ?? null, $data['note'] ?? null);

        return back()->with('status', __('Paid: :site is open until :date.', ['site' => $teacher->display_name, 'date' => $invoice->period_to->format('d M Y')]));
    }

    public function block(Request $request, Teacher $teacher): RedirectResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'max:200']]);
        $this->billing->block($teacher, $data['reason']);

        return back()->with('status', __(':site is blocked.', ['site' => $teacher->display_name]));
    }

    public function unblock(Teacher $teacher): RedirectResponse
    {
        $this->billing->unblock($teacher);

        return back()->with('status', __(':site is unblocked.', ['site' => $teacher->display_name]));
    }

    /**
     * The site's own price / discount, and monthly or yearly.
     */
    public function plan(Request $request, Teacher $teacher): RedirectResponse
    {
        $data = $request->validate([
            'billing_cycle' => ['required', 'in:monthly,yearly'],
            'price_override' => ['nullable', 'numeric', 'min:0', 'max:10000000'],
            'discount_percent' => ['nullable', 'integer', 'min:0', 'max:100'],
            'discount_until' => ['nullable', 'date'],
        ]);
        $teacher->forceFill([
            'billing_cycle' => $data['billing_cycle'],
            'price_override' => $data['price_override'] ?? null,
            'discount_percent' => $data['discount_percent'] ?: null,
            'discount_until' => $data['discount_until'] ?? null,
        ])->save();
        AuditLogger::log('billing.plan_changed', $teacher, $data, $teacher->id);

        return back()->with('status', __('Plan saved.'));
    }
}
