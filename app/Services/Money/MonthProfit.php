<?php

namespace App\Services\Money;

use App\Models\Expense;
use App\Models\IncomeSplit;
use App\Models\Offering;
use App\Models\PaymentLine;
use App\Models\TeacherPayout;
use App\Models\User;
use App\Support\Month;
use Illuminate\Support\Collection;

/**
 * A month's money, from the splits written when each receipt was made:
 *
 *   collected        everything students and others paid
 *   teachers         each teacher's part of their classes' fees and extras
 *   institute        the rest, with admission and other income
 *   − expenses       by kind
 *   = profit         institute income less expenses
 *
 * Voided receipts and expenses are left out.
 */
class MonthProfit
{
    /**
     * @return array<string, mixed>
     */
    public function for(string $month): array
    {
        $splits = IncomeSplit::query()->valid()->where('month', $month)
            ->get(['id', 'kind', 'offering_id', 'instructor_id', 'amount', 'teacher_pct', 'teacher_amount', 'institute_amount', 'payment_line_id']);

        $classes = Offering::query()->whereIn('id', $splits->pluck('offering_id')->filter()->unique())->get(['id', 'title', 'instructor_id'])->keyBy('id');
        $people = User::query()->whereIn('id', $splits->pluck('instructor_id')->filter()->unique())->get(['id', 'name', 'nexora_teacher_id'])->keyBy('id');
        $payouts = TeacherPayout::query()->where('month', $month)->with('payer:id,name')->get()->keyBy('instructor_id');
        $labels = PaymentLine::query()->whereIn('id', $splits->where('kind', PaymentLine::INCOME)->pluck('payment_line_id'))->pluck('label', 'id');

        $perClass = $splits->whereNotNull('offering_id')->groupBy('offering_id')->map(fn (Collection $g, $id) => [
            'class' => $classes->get($id),
            'teacher' => $people->get($g->firstWhere('instructor_id')?->instructor_id),
            'fees' => (float) $g->where('kind', PaymentLine::CLASS_FEE)->sum('amount'),
            'extras' => (float) $g->where('kind', PaymentLine::ITEM)->sum('amount'),
            'pcts' => $g->pluck('teacher_pct')->map(fn ($p) => (float) $p)->unique()->sort()->values()->all(),
            'teacher_amount' => (float) $g->sum('teacher_amount'),
            'institute_amount' => (float) $g->sum('institute_amount'),
        ])->sortByDesc(fn ($r) => $r['fees'] + $r['extras'])->values();

        $perTeacher = $splits->whereNotNull('instructor_id')->groupBy('instructor_id')->map(fn (Collection $g, $id) => [
            'teacher' => $people->get($id),
            'classes' => $g->pluck('offering_id')->unique()->count(),
            'collected' => (float) $g->sum('amount'),
            'amount' => (float) $g->sum('teacher_amount'),
            'payout' => $payouts->get($id),
        ])->sortByDesc('amount')->values();

        $expenses = Expense::query()->valid()->where('month', $month)->with('category:id,name')->get();
        $byCategory = $expenses->groupBy('expense_category_id')->map(fn (Collection $g) => [
            'name' => $g->first()->category?->name ?? '—', 'amount' => (float) $g->sum('amount'), 'count' => $g->count(),
        ])->sortByDesc('amount')->values();

        $income = [
            'class_fees' => (float) $splits->where('kind', PaymentLine::CLASS_FEE)->sum('amount'),
            'admission' => (float) $splits->where('kind', PaymentLine::ADMISSION)->sum('amount'),
            'extras' => (float) $splits->where('kind', PaymentLine::ITEM)->sum('amount'),
            'other' => (float) $splits->where('kind', PaymentLine::INCOME)->sum('amount'),
        ];
        $otherByType = $splits->where('kind', PaymentLine::INCOME)->groupBy(fn ($s) => $labels[$s->payment_line_id] ?? __('Other'))
            ->map(fn ($g, $name) => ['name' => $name, 'amount' => (float) $g->sum('amount')])->values();

        $collected = (float) $splits->sum('amount');
        $teachers = (float) $splits->sum('teacher_amount');
        $institute = (float) $splits->sum('institute_amount');
        $spent = (float) $expenses->sum('amount');

        return [
            'month' => $month,
            'income' => $income,
            'other_by_type' => $otherByType,
            'total_income' => $collected,
            'shares' => $teachers,
            'institute_income' => $institute,
            'classes' => $perClass,
            'teachers' => $perTeacher,
            'expenses' => $byCategory,
            'total_expenses' => $spent,
            'profit' => round($institute - $spent, 2),
        ];
    }

    /**
     * What can still be spent in this month: institute income − expenses so far.
     */
    public function leftToSpend(string $month): float
    {
        return max(0, $this->for($month)['profit']);
    }

    /**
     * One teacher's month: per class, what came in and their part.
     *
     * @return array{rows: Collection<int, array<string, mixed>>, total: float, payout: ?TeacherPayout}
     */
    public function forTeacher(User $teacher, string $month): array
    {
        $splits = IncomeSplit::query()->valid()->where('month', $month)->where('instructor_id', $teacher->id)->with('offering:id,title')->get();

        return [
            'rows' => $splits->groupBy('offering_id')->map(fn (Collection $g) => [
                'class' => $g->first()->offering,
                'fees' => (float) $g->where('kind', PaymentLine::CLASS_FEE)->sum('amount'),
                'extras' => (float) $g->where('kind', PaymentLine::ITEM)->sum('amount'),
                'pcts' => $g->pluck('teacher_pct')->map(fn ($p) => (float) $p)->unique()->sort()->values()->all(),
                'amount' => (float) $g->sum('teacher_amount'),
                'payments' => $g->pluck('receipt_id')->unique()->count(),
            ])->sortByDesc('amount')->values(),
            'total' => (float) $splits->sum('teacher_amount'),
            'payout' => TeacherPayout::query()->where('instructor_id', $teacher->id)->where('month', $month)->first(),
        ];
    }

    /**
     * The last 12 months up to this one, oldest first.
     *
     * @return list<array{month: string, income: float, out: float, profit: float}>
     */
    public function trend(string $upTo): array
    {
        $months = [];
        for ($m = $upTo, $i = 0; $i < 12; $i++, $m = Month::previous($m)) {
            $months[] = $m;
        }

        return array_map(function (string $m) {
            $p = $this->for($m);

            return ['month' => $m, 'income' => $p['total_income'], 'out' => $p['shares'] + $p['total_expenses'], 'profit' => $p['profit']];
        }, array_reverse($months));
    }
}
