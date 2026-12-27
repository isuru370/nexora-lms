<?php

namespace App\Http\Controllers\Manage;

use App\Http\Controllers\Controller;
use App\Models\IncomeType;
use App\Models\Student;
use App\Models\User;
use App\Services\Payments\Payments;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Other income at the office (ID card, certificate…), for a student or
 * someone named. A receipt at once.
 */
class IncomeController extends Controller
{
    public function __construct(private Payments $payments) {}

    public function create(Request $request): View
    {
        IncomeType::ensureDefaults();
        $student = $request->filled('student') ? Student::query()->with('user')->find((int) $request->query('student')) : null;

        return view('manage.payments.income', [
            'types' => IncomeType::query()->where('is_active', true)->orderBy('sort')->orderBy('id')->get(),
            'student' => $student,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'income_type_id' => ['required', 'integer', Rule::exists('income_types', 'id')->where('teacher_id', $this->payments->siteForView()->id)->where('is_active', true)],
            'student_id' => ['nullable', 'integer'],
            'payer_name' => ['required_without:student_id', 'nullable', 'string', 'max:100'],
            'amount' => ['required', 'numeric', 'min:1', 'max:10000000'],
            'method' => ['required', Rule::in(['cash', 'bank'])],
            'note' => ['nullable', 'string', 'max:200'],
        ], ['payer_name.required_without' => __('Pick a student or type the name of who paid.')]);

        $student = filled($data['student_id'] ?? null) ? Student::query()->findOrFail((int) $data['student_id']) : null;
        /** @var User $user */
        $user = $request->user();

        $payment = $this->payments->recordIncome($student, $data['payer_name'] ?? null, IncomeType::query()->findOrFail($data['income_type_id']),
            (float) $data['amount'], $data['method'], $data['note'] ?? null, $user);

        return redirect()->route('manage.payments.receipt', $payment)->with('status', __('Saved. Receipt :no.', ['no' => $payment->receipt_no]));
    }

    /**
     * Find a student by name or number. No phone numbers.
     */
    public function students(Request $request): JsonResponse
    {
        $q = trim((string) $request->query('q'));
        if (mb_strlen($q) < 2) {
            return response()->json([]);
        }

        return response()->json(Student::query()
            ->where(fn ($w) => $w->where('student_code', 'like', '%'.$q.'%')->orWhereHas('user', fn ($u) => $u->where('name', 'like', '%'.$q.'%')))
            ->with('user')->limit(15)->get()
            ->map(fn (Student $s) => ['id' => $s->id, 'name' => $s->user?->name ?? '—', 'code' => (string) $s->student_code])->values());
    }
}
