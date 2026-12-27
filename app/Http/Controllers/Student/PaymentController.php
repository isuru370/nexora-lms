<?php

namespace App\Http\Controllers\Student;

use App\Enums\EnrolmentStatus;
use App\Http\Controllers\Controller;
use App\Models\Offering;
use App\Models\Payment;
use App\Models\User;
use App\Services\Access\AccessService;
use App\Services\Payments\Payments;
use App\Support\CurrentStudent;
use App\Tenancy\CurrentTeacher;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * The student pays a class fee: months, the bank details, the slip.
 * Their payments and receipts.
 */
class PaymentController extends Controller
{
    public function __construct(private Payments $payments) {}

    public function index(): View
    {
        $student = CurrentStudent::get() ?? abort(403);

        return view('student.payments', [
            'payments' => Payment::query()->where('student_id', $student->id)->with('offering')->latest('id')->paginate(20),
        ]);
    }

    public function create(Offering $offering, AccessService $access, CurrentTeacher $current): View|RedirectResponse
    {
        $enrolment = $this->enrolment($offering, $access);
        $months = $this->payments->payableMonths($enrolment);

        if ($months === []) {
            return redirect()->route('tenant.offerings.show', $offering)->with('status', __('Nothing to pay right now: these months are paid or waiting to be checked.'));
        }

        return view('student.pay', [
            'offering' => $offering,
            'enrolment' => $enrolment,
            'months' => $months,
            'site' => $current->require(),
        ]);
    }

    public function store(Request $request, Offering $offering, AccessService $access): RedirectResponse
    {
        $enrolment = $this->enrolment($offering, $access);

        $data = $request->validate([
            'months' => ['required', 'array', 'min:1', 'max:'.Payment::MAX_MONTHS],
            'months.*' => ['string', 'regex:/^\d{4}-\d{2}$/'],
            'slip' => ['required', 'file', 'mimes:jpg,jpeg,png,webp,pdf', 'max:4096'],
            'paid_on' => ['nullable', 'date', 'before_or_equal:today', 'after:-60 days'],
            'bank_ref' => ['nullable', 'string', 'max:60'],
        ], [
            'months.required' => __('Pick the months you paid for.'),
            'slip.required' => __('Add a photo of the slip.'),
            'slip.mimes' => __('The slip must be a photo (JPG, PNG) or a PDF.'),
        ]);

        /** @var User $user */
        $user = $request->user();
        $payment = $this->payments->submitSlip($enrolment, $data['months'], $request->file('slip'), $data['paid_on'] ?? null, $data['bank_ref'] ?? null, $user);

        return redirect()->route('tenant.offerings.show', $offering)
            ->with('status', __('Slip sent for :months. We will check it soon; the class opens when it is approved.', ['months' => $payment->monthsLabel()]));
    }

    public function slip(Payment $payment): BinaryFileResponse
    {
        $this->ensureMine($payment);
        $path = $this->payments->slip($payment) ?? abort(404);

        return response()->file($path, ['Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff']);
    }

    public function receipt(Payment $payment): View
    {
        $this->ensureMine($payment);
        abort_unless($payment->isApproved(), 404);

        return view('payments.receipt', ['payment' => $payment->load(['student.user', 'offering', 'reviewer']), 'back' => route('student.payments')]);
    }

    private function enrolment(Offering $offering, AccessService $access)
    {
        $enrolment = $access->enrolmentFor(CurrentStudent::get(), $offering);
        abort_unless($enrolment && $enrolment->status === EnrolmentStatus::Active && $offering->isClass() && ! $enrolment->isFree(), 404);

        return $enrolment->loadMissing(['offering', 'feeOption']);
    }

    private function ensureMine(Payment $payment): void
    {
        abort_unless(CurrentStudent::get()?->id === $payment->student_id, 404);
    }
}
