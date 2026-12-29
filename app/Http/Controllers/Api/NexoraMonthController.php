<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\PaymentLine;
use App\Models\Receipt;
use App\Services\Money\MonthProfit;
use App\Support\Month;
use App\Tenancy\CurrentTeacher;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * For the institute's own Nexora (physical classes): one month of online
 * money, so Nexora can show it next to, never inside, its physical income.
 *
 *   GET https://<site>.<base>/api/nexora/month?month=2026-12
 *   X-Lms-Key: <the key saved in Settings → Teachers → Nexora>
 *
 * Same numbers as the money report (MonthProfit), plus the month's
 * receipts with the student's name. No phone numbers, emails or
 * addresses ever leave here. Wrong key, no key or not connected: 404.
 */
class NexoraMonthController extends Controller
{
    public function __invoke(Request $request, CurrentTeacher $current, MonthProfit $profit): JsonResponse
    {
        $site = $current->get();
        $saved = $site?->isInstitute() ? (string) $site->nexora_key : '';
        $given = (string) $request->header('X-Lms-Key', '');

        abort_if($saved === '' || $given === '' || ! hash_equals($saved, $given), 404);

        $month = Month::isValid($request->query('month')) ? $request->query('month') : Month::current();
        $p = $profit->for($month);

        return response()->json([
            'site' => $site->display_name,
            'month' => $month,
            'month_label' => Month::label($month),
            'income' => $p['income'],
            'other_by_type' => $p['other_by_type']->all(),
            'total_income' => $p['total_income'],
            'teacher_shares' => $p['shares'],
            'institute_income' => $p['institute_income'],
            'total_expenses' => $p['total_expenses'],
            'profit' => $p['profit'],
            'teachers' => $p['teachers']->map(fn (array $t) => [
                'name' => $t['teacher']?->name ?? '—',
                'nexora_teacher_id' => $t['teacher']?->nexora_teacher_id,
                'classes' => $t['classes'],
                'collected' => $t['collected'],
                'share' => $t['amount'],
                'paid' => $t['payout']?->paid_at !== null,
                'paid_on' => $t['payout']?->paid_at?->timezone(config('nexora.display_timezone'))->toDateString(),
            ])->all(),
            'classes' => $p['classes']->map(fn (array $c) => [
                'title' => $c['class']?->title ?? '—',
                'teacher' => $c['teacher']?->name,
                'fees' => $c['fees'],
                'extras' => $c['extras'],
                'teacher_pct' => $c['pcts'],
                'teacher_share' => $c['teacher_amount'],
                'institute_share' => $c['institute_amount'],
            ])->all(),
            'expenses' => $p['expenses']->all(),
            'receipts' => $this->receipts($month),
        ]);
    }

    /**
     * Receipts issued in the month (Sri Lanka time), valid ones only, the
     * same as the totals above.
     *
     * @return list<array<string, mixed>>
     */
    private function receipts(string $month): array
    {
        $tz = config('nexora.display_timezone');
        $from = CarbonImmutable::parse($month.'-01', $tz)->startOfMonth();

        return Receipt::query()->valid()
            ->whereBetween('issued_at', [$from->utc(), $from->endOfMonth()->utc()])
            ->with(['student:id,user_id,student_code', 'student.user:id,name', 'payment:id,payer_name', 'payment.lines.offering:id,title'])
            ->orderBy('number')
            ->get()
            ->map(fn (Receipt $r) => [
                'receipt_no' => $r->receipt_no,
                'issued_at' => $r->issued_at->timezone($tz)->format('Y-m-d H:i'),
                'student_code' => $r->student?->student_code,
                'student' => $r->student?->user?->name ?? $r->payment?->payer_name ?? '—',
                'for' => $r->payment?->lines->map(fn (PaymentLine $l) => $l->title())->implode(' + ') ?? '',
                'method' => $r->method,
                'amount' => (float) $r->amount,
            ])->all();
    }
}
