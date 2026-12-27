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
 * Staff with the "payments" permission (a teacher: their own classes only):
 * check slips, approve / reject, take cash, print receipts.
 */
class PaymentController extends Controller
{
    public function __construct(private Payments $payments) {}

    public function index(Request $request): View
    {
        $status = in_array($request->query('status'), [Payment::APPROVED, Payment::REJECTED], true) ? $request->query('status') : Payment::PENDING;
        $classes = Offering::query()->manageableBy($this->user())->orderBy('title')->get(['id', 'title']);
        $classId = (int) $request->query('class');

        $list = Payment::query()
            ->whereIn('offering_id', $classId && $classes->contains('id', $classId) ? [$classId] : $classes->modelKeys())
            ->where('status', $status)
            ->with(['student.user', 'offering'])
            ->when($status === Payment::PENDING, fn ($q) => $q->oldest('id'), fn ($q) => $q->latest('reviewed_at'))
            ->paginate(20)->withQueryString();

        return view('manage.payments.index', [
            'payments' => $list,
            'status' => $status,
            'classes' => $classes,
            'classId' => $classId,
            'counts' => Payment::query()->whereIn('offering_id', $classes->modelKeys())->pending()->count(),
        ]);
    }

    public function show(Payment $payment): View
    {
        $this->ensureMine($payment);

        return view('manage.payments.show', ['payment' => $payment->load(['student.user', 'offering', 'enrolment.feeOption', 'reviewer'])]);
    }

    public function slip(Payment $payment): BinaryFileResponse
    {
        $this->ensureMine($payment);
        $path = $this->payments->slip($payment) ?? abort(404);

        return response()->file($path, ['Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff']);
    }

    public function approve(Payment $payment): RedirectResponse
    {
        $this->ensureMine($payment);
        $this->payments->approve($payment, $this->user());

        return redirect()->route('manage.payments.index')
            ->with('status', __('Approved: :months for :name. Receipt :no.', ['months' => $payment->monthsLabel(), 'name' => $payment->student->user->name, 'no' => $payment->receipt_no]));
    }

    public function reject(Request $request, Payment $payment): RedirectResponse
    {
        $this->ensureMine($payment);
        $data = $request->validate(['reason' => ['required', 'string', 'max:200']]);
        $this->payments->reject($payment, $data['reason'], $this->user());

        return redirect()->route('manage.payments.index')->with('status', __('Rejected. The student sees why and can send a new slip.'));
    }

    public function cash(Request $request, Enrolment $enrolment): RedirectResponse
    {
        abort_unless($enrolment->offering->isManageableBy($this->user()), 404);
        $data = $request->validate([
            'months' => ['required', 'array', 'min:1', 'max:'.Payment::MAX_MONTHS],
            'months.*' => ['string', 'regex:/^\d{4}-\d{2}$/'],
            'amount' => ['required', 'numeric', 'min:0', 'max:10000000'],
        ]);

        $payment = $this->payments->recordCash($enrolment, $data['months'], (float) $data['amount'], $this->user());

        return redirect()->route('manage.payments.receipt', $payment)->with('status', __('Cash saved. Here is the receipt.'));
    }

    public function receipt(Payment $payment): View
    {
        $this->ensureMine($payment);
        abort_unless($payment->isApproved(), 404);

        return view('payments.receipt', ['payment' => $payment->load(['student.user', 'offering', 'reviewer']), 'back' => route('manage.payments.show', $payment)]);
    }

    private function ensureMine(Payment $payment): void
    {
        abort_unless($payment->offering && $payment->offering->isManageableBy($this->user()), 404);
    }

    private function user(): User
    {
        /** @var User $user */
        $user = auth()->user();

        return $user;
    }
}
