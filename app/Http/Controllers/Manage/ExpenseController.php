<?php

namespace App\Http\Controllers\Manage;

use App\Http\Controllers\Controller;
use App\Models\Expense;
use App\Models\ExpenseCategory;
use App\Models\Offering;
use App\Models\Teacher;
use App\Models\User;
use App\Services\Money\MonthProfit;
use App\Support\AuditLogger;
use App\Support\Money;
use App\Support\Month;
use App\Tenancy\CurrentTeacher;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * The month's spending. A month's expenses together cannot be more than
 * that month's income less the teachers' shares. Owner and assistants with
 * the "reports" permission.
 */
class ExpenseController extends Controller
{
    public function __construct(private MonthProfit $profit) {}

    public function index(Request $request): View
    {
        $month = Month::isValid($request->query('month')) ? $request->query('month') : Month::current();
        ExpenseCategory::ensureDefaults();

        return view('manage.expenses.index', [
            'month' => $month,
            'expenses' => Expense::query()->where('month', $month)->with(['category', 'offering:id,title', 'creator:id,name'])->latest('spent_on')->latest('id')->get(),
            'p' => $this->profit->for($month),
            'categories' => ExpenseCategory::query()->where('is_active', true)->orderBy('sort')->orderBy('id')->get(),
            'classes' => Offering::query()->orderBy('title')->get(['id', 'title']),
        ]);
    }

    public function store(Request $request, CurrentTeacher $current): RedirectResponse
    {
        $data = $request->validate([
            'expense_category_id' => ['required', 'integer', Rule::exists('expense_categories', 'id')->where('teacher_id', $current->id())->where('is_active', true)],
            'offering_id' => ['nullable', 'integer', Rule::exists('offerings', 'id')->where('teacher_id', $current->id())],
            // Sri Lanka's today, not the server's.
            'spent_on' => ['required', 'date', 'before_or_equal:'.Month::today()->toDateString()],
            'amount' => ['required', 'numeric', 'min:1', 'max:100000000'],
            'method' => ['required', Rule::in(['cash', 'bank'])],
            'note' => ['nullable', 'string', 'max:200'],
            'bill' => ['nullable', 'file', 'mimes:jpg,jpeg,png,webp,pdf', 'max:4096'],
        ]);

        $site = $current->require();
        $month = substr($data['spent_on'], 0, 7);
        /** @var User $user */
        $user = $request->user();

        $expense = DB::transaction(function () use ($site, $month, $data, $request, $user) {
            // One at a time per site, so two people cannot both spend the same money.
            Teacher::query()->whereKey($site->id)->lockForUpdate()->first();

            $left = $this->profit->leftToSpend($month);
            if ((float) $data['amount'] > $left) {
                throw ValidationException::withMessages(['amount' => __('Only :left is left to spend in :month (its income less teachers\' shares and other expenses).', [
                    'left' => Money::lkr($left), 'month' => Month::label($month),
                ])]);
            }

            return Expense::create([
                'expense_category_id' => $data['expense_category_id'], 'offering_id' => $data['offering_id'] ?? null,
                'spent_on' => $data['spent_on'], 'month' => $month, 'amount' => $data['amount'], 'method' => $data['method'],
                'note' => $data['note'] ?? null, 'created_by' => $user->id,
                'bill_path' => $request->hasFile('bill') ? $request->file('bill')->store('expenses/'.$site->id, 'local') : null,
            ]);
        });

        AuditLogger::log('expense.created', $expense, ['amount' => (float) $expense->amount, 'month' => $month]);

        return redirect()->route('manage.expenses.index', ['month' => $month])->with('status', __('Expense saved.'));
    }

    public function void(Request $request, Expense $expense): RedirectResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'max:200']], ['reason.required' => __('Say why it is voided.')]);
        abort_if($expense->isVoid(), 422);

        /** @var User $user */
        $user = $request->user();
        $expense->update(['voided_at' => now(), 'voided_by' => $user->id, 'void_reason' => $data['reason']]);
        AuditLogger::log('expense.voided', $expense, ['reason' => $data['reason']]);

        return redirect()->route('manage.expenses.index', ['month' => $expense->month])->with('status', __('Expense voided.'));
    }

    public function bill(Expense $expense): BinaryFileResponse
    {
        abort_unless($expense->bill_path && Storage::disk('local')->exists($expense->bill_path), 404);

        return response()->file(Storage::disk('local')->path($expense->bill_path), ['Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff']);
    }
}
