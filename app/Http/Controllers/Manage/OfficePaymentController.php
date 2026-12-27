<?php

namespace App\Http\Controllers\Manage;

use App\Http\Controllers\Controller;
use App\Models\Payment;
use App\Models\Student;
use App\Models\User;
use App\Services\Payments\Payments;
use App\Support\AuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * The owner / an assistant takes money for a student at the office: class
 * months, extras (seminar, tute, paper, also office-only ones) and the
 * admission fee. Approved at once, with a receipt. Also: waive the
 * admission fee, or ask an older student for it.
 */
class OfficePaymentController extends Controller
{
    public function __construct(private Payments $payments) {}

    public function create(Student $student): View
    {
        $open = $this->payments->payable($student, online: false);

        return view('manage.payments.office', [
            'student' => $student->load('user'),
            'admission' => $open['admission'],
            'admissionState' => $this->payments->admissionState($student),
            'classes' => $open['classes'],
            'site' => $this->payments->siteForView(),
        ]);
    }

    public function store(Request $request, Student $student): RedirectResponse
    {
        $data = $request->validate([
            'lines' => ['nullable', 'array', 'max:20'],
            'lines.*' => ['array', 'max:'.Payment::MAX_MONTHS],
            'lines.*.*' => ['string', 'regex:/^\d{4}-\d{2}$/'],
            'items' => ['nullable', 'array', 'max:30'],
            'items.*' => ['integer'],
            'admission' => ['nullable', 'boolean'],
            'method' => ['required', Rule::in(['cash', 'bank'])],
            'note' => ['nullable', 'string', 'max:200'],
        ], ['lines.*.max' => __('Up to :max months for each class.', ['max' => Payment::MAX_MONTHS])]);

        $payment = $this->payments->recordAtOffice($student, [
            'months' => $data['lines'] ?? [], 'items' => $data['items'] ?? [], 'admission' => $request->boolean('admission'),
        ], $data['method'], $data['note'] ?? null, $this->user($request));

        return redirect()->route('manage.payments.receipt', $payment)->with('status', __('Saved. Receipt :no.', ['no' => $payment->receipt_no]));
    }

    /**
     * waive (with a reason) | due (ask for it) | none (not needed)
     */
    public function admission(Request $request, Student $student): RedirectResponse
    {
        $data = $request->validate([
            'action' => ['required', Rule::in(['waive', 'due', 'none'])],
            'reason' => ['exclude_unless:action,waive', 'required', 'string', 'max:200'],
        ], ['reason.required' => __('Say why it is waived.')]);

        abort_if($student->admission === Student::ADMISSION_PAID, 422, __('The admission fee is already paid. Void its receipt first.'));

        $student->forceFill([
            'admission' => match ($data['action']) {
                'waive' => Student::ADMISSION_WAIVED, 'due' => Student::ADMISSION_DUE, default => null,
            },
            'admission_note' => $data['reason'] ?? null,
        ])->save();
        AuditLogger::log('student.admission', $student, ['action' => $data['action'], 'reason' => $data['reason'] ?? null]);

        return back()->with('status', __('Admission saved.'));
    }

    private function user(Request $request): User
    {
        /** @var User $user */
        $user = $request->user();

        return $user;
    }
}
