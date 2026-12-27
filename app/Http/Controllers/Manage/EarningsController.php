<?php

namespace App\Http\Controllers\Manage;

use App\Http\Controllers\Controller;
use App\Models\IncomeSplit;
use App\Models\TeacherPayout;
use App\Models\User;
use App\Services\Money\MonthProfit;
use App\Support\Month;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * An institute teacher's own earnings: their part of each class, month by
 * month, and whether it was paid to them (Settings → Teachers allows it).
 */
class EarningsController extends Controller
{
    public function __invoke(Request $request, MonthProfit $profit): View
    {
        /** @var User $user */
        $user = $request->user();
        abort_unless($user->seesEarnings(), 403);

        $month = Month::isValid($request->query('month')) ? $request->query('month') : Month::current();
        $months = [];
        for ($m = Month::current(), $i = 0; $i < 12; $i++, $m = Month::previous($m)) {
            $months[] = $m;
        }

        $totals = IncomeSplit::query()->valid()->where('instructor_id', $user->id)->whereIn('month', $months)
            ->selectRaw('month, sum(teacher_amount) as amount')->groupBy('month')->pluck('amount', 'month');
        $paid = TeacherPayout::query()->where('instructor_id', $user->id)->whereIn('month', $months)->get()->keyBy('month');

        return view('manage.earnings', [
            'month' => $month,
            'mine' => $profit->forTeacher($user, $month),
            'history' => collect($months)->map(fn ($m) => ['month' => $m, 'amount' => (float) ($totals[$m] ?? 0), 'payout' => $paid->get($m)]),
        ]);
    }
}
