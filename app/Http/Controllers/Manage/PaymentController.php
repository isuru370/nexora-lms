<?php

namespace App\Http\Controllers\Manage;

use App\Http\Controllers\Controller;
use App\Models\Enrolment;
use App\Models\Offering;
use App\Models\Payment;
use App\Models\User;
use App\Services\Payments\Payments;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * The owner and assistants with the "payments" permission: check slips,
 * approve / reject, take cash, print receipts. Institute teachers never
 * reach these pages (see the routes), so they never see a slip or what a
 * student paid for another teacher's class.
 */
class PaymentController extends Controller
{
    public function __construct(private Payments $payments) {}

    public function index(Request $request): View
    {
        $status = in_array($request->query('status'), [Payment::APPROVED, Payment::REJECTED], true) ? $request->query('status') : Payment::PENDING;
        $classes = Offering::query()->orderBy('title')->get(['id', 'title']);
        $classId = (int) $request->query('class');

        $list = Payment::query()
            ->when($classId && $classes->contains('id', $classId), fn ($q) => $q->forClasses([$classId]))
            ->where('status', $status)
            ->with(['student.user', 'lines.offering'])
            ->when($status === Payment::PENDING, fn ($q) => $q->oldest('id'), fn ($q) => $q->latest('reviewed_at'))
            ->paginate(20)->withQueryString();

        return view('manage.payments.index', [
            'payments' => $list,
            'status' => $status,
            'classes' => $classes,
            'classId' => $classId,
            'counts' => Payment::query()->pending()->count(),
        ]);
    }

    public function show(Payment $payment): View
    {
        return view('manage.payments.show', ['payment' => $payment->load(['student.user', 'lines.offering', 'lines.enrolment.feeOption', 'lines.enrolment.offering', 'reviewer'])]);
    }

    public function slip(Payment $payment): BinaryFileResponse
    {
        $path = $this->payments->slip($payment) ?? abort(404);

        return response()->file($path, ['Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff']);
    }

    public function approve(Payment $payment): RedirectResponse
    {
        $this->payments->approve($payment, $this->user());

        return redirect()->route('manage.payments.index')
            ->with('status', __('Approved for :name. Receipt :no.', ['name' => $payment->student->user->name, 'no' => $payment->receipt_no]));
    }

    public function reject(Request $request, Payment $payment): RedirectResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'max:200']]);
        $this->payments->reject($payment, $data['reason'], $this->user());

        return redirect()->route('manage.payments.index')->with('status', __('Rejected. The student sees why and can send a new slip.'));
    }

    public function cash(Request $request, Enrolment $enrolment): RedirectResponse
    {
        $data = $request->validate([
            'months' => ['required', 'array', 'min:1', 'max:'.Payment::MAX_MONTHS],
            'months.*' => ['string', 'regex:/^\d{4}-\d{2}$/'],
            'amount' => ['required', 'numeric', 'min:0', 'max:10000000'],
        ]);

        $payment = $this->payments->recordCash($enrolment->load('student'), $data['months'], (float) $data['amount'], $this->user());

        return redirect()->route('manage.payments.receipt', $payment)->with('status', __('Cash saved. Here is the receipt.'));
    }

    public function receipt(Payment $payment): View
    {
        abort_unless($payment->isApproved(), 404);

        return view('payments.receipt', ['payment' => $payment->load(['student.user', 'lines.offering', 'reviewer']), 'back' => route('manage.payments.show', $payment)]);
    }

    private function user(): User
    {
        /** @var User $user */
        $user = auth()->user();

        return $user;
    }
}
