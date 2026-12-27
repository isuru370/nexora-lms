<?php

namespace App\Services\Money;

use App\Models\Expense;
use App\Models\Offering;
use App\Models\PaymentLine;
use App\Models\Receipt;
use App\Models\TeacherPayout;
use App\Support\Month;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * A month's money, by the day it came in (receipts) and the month an
 * expense counts in:
 *
 *   income   class fees (per class), admission, class extras, other income
 * − shares   each institute teacher's % of their class's fees
 * − expenses by category
 * = profit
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
        $tz = config('nexora.display_timezone');
        $start = CarbonImmutable::createFromFormat('!Y-m', $month, $tz)->startOfMonth();

        $lines = PaymentLine::query()
            ->whereHas('payment.receipt', fn ($q) => $q->valid()->whereBetween('issued_at', [$start->utc(), $start->endOfMonth()->utc()]))
            ->get(['id', 'kind', 'offering_id', 'income_type_id', 'label', 'amount']);

        $classIds = $lines->pluck('offering_id')->filter()->unique();
        $classes = Offering::query()->whereIn('id', $classIds)->with('instructor:id,name')->get()->keyBy('id');
        $payouts = TeacherPayout::query()->where('month', $month)->with('payer:id,name')->get()->keyBy('offering_id');

        // Per class: fees, extras, the teacher's share.
        $perClass = $classIds->map(function ($id) use ($lines, $classes, $payouts) {
            $class = $classes->get($id);
            $fees = (float) $lines->where('offering_id', $id)->where('kind', PaymentLine::CLASS_FEE)->sum('amount');
            $extras = (float) $lines->where('offering_id', $id)->where('kind', PaymentLine::ITEM)->sum('amount');
            $pct = $class?->instructor_id && $class->teacher_share !== null ? (float) $class->teacher_share : 0.0;

            return [
                'class' => $class, 'fees' => $fees, 'extras' => $extras, 'pct' => $pct,
                'share' => round($fees * $pct / 100, 2), 'payout' => $payouts->get($id),
            ];
        })->sortByDesc(fn ($r) => $r['fees'] + $r['extras'])->values();

        $expenses = Expense::query()->valid()->where('month', $month)->with('category:id,name')->get();
        $byCategory = $expenses->groupBy('expense_category_id')->map(fn (Collection $g) => [
            'name' => $g->first()->category?->name ?? '—', 'amount' => (float) $g->sum('amount'), 'count' => $g->count(),
        ])->sortByDesc('amount')->values();

        $income = [
            'class_fees' => (float) $lines->where('kind', PaymentLine::CLASS_FEE)->sum('amount'),
            'admission' => (float) $lines->where('kind', PaymentLine::ADMISSION)->sum('amount'),
            'extras' => (float) $lines->where('kind', PaymentLine::ITEM)->sum('amount'),
            'other' => (float) $lines->where('kind', PaymentLine::INCOME)->sum('amount'),
        ];
        $otherByType = $lines->where('kind', PaymentLine::INCOME)->groupBy(fn ($l) => $l->label ?? __('Other'))
            ->map(fn ($g, $name) => ['name' => $name, 'amount' => (float) $g->sum('amount')])->values();

        $totalIncome = array_sum($income);
        $shares = (float) $perClass->sum('share');
        $spent = (float) $expenses->sum('amount');

        return [
            'month' => $month,
            'income' => $income,
            'other_by_type' => $otherByType,
            'total_income' => $totalIncome,
            'classes' => $perClass,
            'shares' => $shares,
            'expenses' => $byCategory,
            'total_expenses' => $spent,
            'profit' => round($totalIncome - $shares - $spent, 2),
            'receipts' => Receipt::query()->valid()->whereBetween('issued_at', [$start->utc(), $start->endOfMonth()->utc()])->count(),
        ];
    }

    /**
     * What can still be spent in this month: income − shares − expenses so far.
     */
    public function leftToSpend(string $month): float
    {
        return max(0, $this->for($month)['profit']);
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
