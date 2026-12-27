<?php

namespace App\Http\Controllers\Student;

use App\Http\Controllers\Controller;
use App\Models\Payment;
use App\Models\User;
use App\Services\Payments\Payments;
use App\Support\CurrentStudent;
use App\Support\Month;
use App\Tenancy\CurrentTeacher;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * The student pays class fees: one slip for one or more classes.
 * Their payments and receipts.
 */
class PaymentController extends Controller
{
    public function __construct(private Payments $payments) {}

    public function index(): View
    {
        $student = CurrentStudent::get() ?? abort(403);

        return view('student.payments', [
            'payments' => Payment::query()->where('student_id', $student->id)->with(['lines.offering', 'receipt'])->latest('id')->paginate(20),
            'canPay' => $this->payments->hasSomethingToPay($student),
        ]);
    }

    /**
     * ?class=<slug> starts with that class's first open month ticked.
     */
    public function create(Request $request, CurrentTeacher $current): View|RedirectResponse
    {
        $student = CurrentStudent::get() ?? abort(403);
        $open = $this->payments->payable($student);

        if ($open['admission'] === null && $open['classes']->isEmpty()) {
            return redirect()->route('student.payments')->with('status', __('Nothing to pay right now: everything is paid or waiting to be checked.'));
        }

        $start = $open['classes']->first(fn ($row) => $row['enrolment']->offering->slug === $request->query('class'))
            ?? ($open['classes']->count() === 1 ? $open['classes']->first() : null);

        return view('student.pay', [
            'admission' => $open['admission'],
            'classes' => $open['classes'],
            'picked' => old('lines', $start && $start['months'] !== [] ? [$start['enrolment']->id => [$start['months'][0]]] : []),
            'pickedItems' => array_map('intval', old('items', [])),
            'site' => $current->require(),
            'student' => $student,
            'back' => $start && $request->query('class') ? route('tenant.offerings.show', $start['enrolment']->offering) : route('student.payments'),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $student = CurrentStudent::get() ?? abort(403);

        $data = $request->validate([
            'lines' => ['nullable', 'array', 'max:20'],
            'lines.*' => ['array', 'max:'.Payment::MAX_MONTHS],
            'lines.*.*' => ['string', 'regex:/^\d{4}-\d{2}$/'],
            'items' => ['nullable', 'array', 'max:30'],
            'items.*' => ['integer'],
            'slip' => ['required', 'file', 'mimes:jpg,jpeg,png,webp,pdf', 'max:4096'],
            // Sri Lanka's today (the server runs in UTC).
            'paid_on' => ['nullable', 'date', 'before_or_equal:'.Month::today()->toDateString(), 'after:-60 days'],
            'bank_ref' => ['nullable', 'string', 'max:60'],
        ], [
            'lines.*.max' => __('Up to :max months for each class.', ['max' => Payment::MAX_MONTHS]),
            'slip.required' => __('Add a photo of the slip.'),
            'slip.mimes' => __('The slip must be a photo (JPG, PNG) or a PDF.'),
        ]);

        /** @var User $user */
        $user = $request->user();
        $payment = $this->payments->submitSlip($student, ['months' => $data['lines'] ?? [], 'items' => $data['items'] ?? []],
            $request->file('slip'), $data['paid_on'] ?? null, $data['bank_ref'] ?? null, $user);

        return redirect()->route('student.payments')
            ->with('status', __('Slip sent (:amount). We will check it soon; the classes open when it is approved.', ['amount' => $payment->amountLabel()]));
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
        abort_unless($payment->receipt_no !== null, 404);

        return view('payments.receipt', ['payment' => $payment->load(['student.user', 'lines.offering', 'reviewer', 'receipt']), 'back' => route('student.payments')]);
    }

    private function ensureMine(Payment $payment): void
    {
        abort_unless(CurrentStudent::get()?->id === $payment->student_id, 404);
    }
}
