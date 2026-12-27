<?php

namespace App\Http\Controllers\Manage;

use App\Http\Controllers\Controller;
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
            $row([__('Total collected'), $p['total_income']], true);
            $row([]);
            $row([__('Class'), __('Teacher'), __('Fees'), __('Extras'), __('Teacher %'), __('Teacher'), __('Institute')], true);
            foreach ($p['classes'] as $c) {
                $row([$c['class']?->title ?? '—', (string) $c['teacher']?->name, $c['fees'], $c['extras'], implode(' / ', $c['pcts']), $c['teacher_amount'], $c['institute_amount']]);
            }
            $row([]);
            $row([__('Teacher'), __('Collected'), __('Teacher income'), __('Paid')], true);
            foreach ($p['teachers'] as $t) {
                $row([(string) $t['teacher']?->name, $t['collected'], $t['amount'], $t['payout'] ? $t['payout']->paid_at->timezone(config('nexora.display_timezone'))->format('Y-m-d') : '']);
            }
            $row([]);
            $row([__('Total collected'), $p['total_income']], true);
            $row([__('Teachers\' income'), $p['shares']], true);
            $row([__('Institute income'), $p['institute_income']], true);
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
     * Mark a teacher's income for the month as paid (the amount on the report).
     */
    public function payout(Request $request, User $instructor): RedirectResponse
    {
        $this->ensureTeacher($instructor);
        $data = $request->validate(['month' => ['required', 'regex:/^\d{4}-(0[1-9]|1[0-2])$/'], 'note' => ['nullable', 'string', 'max:200']]);
        $row = collect($this->profit->for($data['month'])['teachers'])->first(fn ($t) => $t['teacher']?->is($instructor));
        abort_unless($row && $row['amount'] > 0, 422, __('This teacher has no income in this month.'));

        /** @var User $user */
        $user = $request->user();
        $payout = TeacherPayout::query()->updateOrCreate(['instructor_id' => $instructor->id, 'month' => $data['month']], [
            'amount' => $row['amount'], 'note' => $data['note'] ?? null, 'paid_at' => now(), 'paid_by' => $user->id,
        ]);
        AuditLogger::log('teacher.payout', $payout, ['teacher' => $instructor->name, 'month' => $data['month'], 'amount' => $row['amount']]);

        return redirect()->route('manage.reports.index', ['month' => $data['month']])->with('status', __('Marked as paid to :name.', ['name' => $instructor->name]));
    }

    public function unpayout(Request $request, User $instructor): RedirectResponse
    {
        $this->ensureTeacher($instructor);
        $month = $this->month($request);
        TeacherPayout::query()->where('instructor_id', $instructor->id)->where('month', $month)->delete();
        AuditLogger::log('teacher.payout.undone', $instructor, ['month' => $month]);

        return redirect()->route('manage.reports.index', ['month' => $month])->with('status', __('Marked as not paid.'));
    }

    private function ensureTeacher(User $instructor): void
    {
        abort_unless($instructor->teacher_id === app(CurrentTeacher::class)->id() && $instructor->isInstructor(), 404);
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
