<?php

namespace App\Http\Controllers\Manage;

use App\Http\Controllers\Controller;
use App\Models\Offering;
use App\Models\TeacherPayout;
use App\Models\User;
use App\Services\Money\MonthProfit;
use App\Support\AuditLogger;
use App\Support\Month;
use App\Tenancy\CurrentTeacher;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Common\Entity\Style\Style;
use OpenSpout\Writer\XLSX\Writer;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * The monthly money report: income, teachers' shares, expenses, profit,
 * the last 12 months; Excel and PDF; mark a teacher's share paid.
 */
class ReportController extends Controller
{
    public function __construct(private MonthProfit $profit) {}

    public function index(Request $request): View
    {
        $month = $this->month($request);

        return view('manage.reports.index', [
            'month' => $month, 'p' => $this->profit->for($month), 'trend' => $this->profit->trend($month),
            'months' => $this->months(),
        ]);
    }

    public function print(Request $request): View
    {
        $month = $this->month($request);
        AuditLogger::log('report.profit.print', null, ['month' => $month]);

        return view('manage.reports.print', [
            'month' => $month, 'p' => $this->profit->for($month), 'site' => app(CurrentTeacher::class)->require(),
            'back' => route('manage.reports.index', ['month' => $month]),
        ]);
    }

    public function export(Request $request): StreamedResponse
    {
        $month = $this->month($request);
        $p = $this->profit->for($month);
        AuditLogger::log('report.profit.excel', null, ['month' => $month]);

        return response()->streamDownload(function () use ($p, $month) {
            $w = new Writer;
            $w->openToFile('php://output');
            $b = (new Style)->withFontBold(true);
            $row = fn (array $v, bool $bold = false) => $w->addRow($bold ? Row::fromValuesWithStyle($v, $b) : Row::fromValues($v));

            $row([__('Money report').' · '.Month::label($month)], true);
            $row([]);
            $row([__('Income'), __('LKR')], true);
            $row([__('Class fees'), $p['income']['class_fees']]);
            $row([__('Admission'), $p['income']['admission']]);
            $row([__('Class extras'), $p['income']['extras']]);
            foreach ($p['other_by_type'] as $o) {
                $row([__('Other').': '.$o['name'], $o['amount']]);
            }
            $row([__('Total income'), $p['total_income']], true);
            $row([]);
            $row([__('Class'), __('Teacher'), __('Fees'), __('Extras'), __('Share %'), __('Teacher share'), __('Paid to teacher')], true);
            foreach ($p['classes'] as $c) {
                $row([$c['class']?->title ?? '—', (string) $c['class']?->instructor?->name, $c['fees'], $c['extras'], $c['pct'], $c['share'],
                    $c['payout'] ? $c['payout']->paid_at->timezone(config('nexora.display_timezone'))->format('Y-m-d') : '']);
            }
            $row([__('Teachers\' shares'), '', '', '', '', $p['shares']], true);
            $row([]);
            $row([__('Expenses'), __('LKR')], true);
            foreach ($p['expenses'] as $e) {
                $row([$e['name'], $e['amount']]);
            }
            $row([__('Total expenses'), $p['total_expenses']], true);
            $row([]);
            $row([__('Profit'), $p['profit']], true);
            $w->close();
        }, 'money-report-'.$month.'.xlsx', ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', 'Cache-Control' => 'private, no-store']);
    }

    /**
     * Mark a class's teacher share for the month as paid (the amount on the report).
     */
    public function payout(Request $request, Offering $offering): RedirectResponse
    {
        $data = $request->validate(['month' => ['required', 'regex:/^\d{4}-(0[1-9]|1[0-2])$/'], 'note' => ['nullable', 'string', 'max:200']]);
        $row = collect($this->profit->for($data['month'])['classes'])->first(fn ($c) => $c['class']?->is($offering));
        abort_unless($row && $row['share'] > 0, 422, __('There is no teacher share for this class in this month.'));

        /** @var User $user */
        $user = $request->user();
        $payout = TeacherPayout::query()->updateOrCreate(['offering_id' => $offering->id, 'month' => $data['month']], [
            'instructor_id' => $offering->instructor_id, 'amount' => $row['share'], 'note' => $data['note'] ?? null,
            'paid_at' => now(), 'paid_by' => $user->id,
        ]);
        AuditLogger::log('teacher.payout', $payout, ['class' => $offering->title, 'month' => $data['month'], 'amount' => $row['share']]);

        return redirect()->route('manage.reports.index', ['month' => $data['month']])->with('status', __('Marked as paid to the teacher.'));
    }

    public function unpayout(Request $request, Offering $offering): RedirectResponse
    {
        $month = $this->month($request);
        TeacherPayout::query()->where('offering_id', $offering->id)->where('month', $month)->delete();
        AuditLogger::log('teacher.payout.undone', $offering, ['month' => $month]);

        return redirect()->route('manage.reports.index', ['month' => $month])->with('status', __('Marked as not paid.'));
    }

    private function month(Request $request): string
    {
        $m = $request->input('month');

        return Month::isValid($m) ? $m : Month::current();
    }

    /**
     * @return list<string>
     */
    private function months(): array
    {
        $out = [];
        for ($m = Month::current(), $i = 0; $i < 24; $i++, $m = Month::previous($m)) {
            $out[] = $m;
        }

        return $out;
    }
}
