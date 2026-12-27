<?php

namespace App\Http\Controllers\Manage;

use App\Http\Controllers\Controller;
use App\Models\Offering;
use App\Models\User;
use App\Services\Reminders\FeeReminders;
use App\Services\Reports\ClassMonthReport;
use App\Support\AuditLogger;
use App\Support\Month;
use App\Tenancy\CurrentTeacher;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Illuminate\View\View;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Common\Entity\Style\Style;
use OpenSpout\Writer\XLSX\Writer;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * A class's students for one month: fee, paid or not, live classes joined,
 * recordings watched. On screen, as Excel, and as a page to print / save as PDF.
 */
class ClassStudentsController extends Controller
{
    public function __construct(private ClassMonthReport $report) {}

    public function index(Request $request, Offering $offering): View
    {
        [$user, $month, $data] = $this->load($request, $offering);
        $rows = $this->filter($data['rows'], $request);

        return view('manage.classes.students', $data + [
            'offering' => $offering,
            'month' => $month,
            'months' => $this->report->months($offering),
            'shown' => $rows,
            'q' => (string) $request->query('q'),
            'group' => $this->group($request),
            'seeMoney' => ClassMonthReport::canSeePayments($user) && $offering->isClass(),
            'seePhones' => $user->seesStudentContacts(),
            'showAdmission' => ClassMonthReport::canSeePayments($user) && self::asksAdmission(),
            // Reminders: the owner / assistants with "payments", for class fees.
            'canRemind' => ! $user->isInstructor() && $user->hasPermission('payments') && $offering->isClass() && ! $data['item'],
            'remindText' => FeeReminders::textFor(app(CurrentTeacher::class)->require()),
            'smsReady' => FeeReminders::smsReady(),
        ]);
    }

    public function print(Request $request, Offering $offering): View
    {
        [$user, $month, $data] = $this->load($request, $offering);
        AuditLogger::log('report.class_students.print', $offering, ['month' => $month]);

        return view('manage.classes.students-print', $data + [
            'offering' => $offering->load('instructor'),
            'month' => $month,
            'shown' => $this->filter($data['rows'], $request),
            'group' => $this->group($request),
            'seeMoney' => ClassMonthReport::canSeePayments($user) && $offering->isClass(),
            'seePhones' => $user->seesStudentContacts(),
            'showAdmission' => ClassMonthReport::canSeePayments($user) && self::asksAdmission(),
            'site' => app(CurrentTeacher::class)->require(),
            'back' => route('manage.classes.students', [$offering] + $request->only(['month', 'q', 'status', 'item'])),
        ]);
    }

    public function export(Request $request, Offering $offering): StreamedResponse
    {
        [$user, $month, $data] = $this->load($request, $offering);
        $rows = $this->filter($data['rows'], $request);
        $seeMoney = ClassMonthReport::canSeePayments($user) && $offering->isClass();
        $seePhones = $user->seesStudentContacts();
        $showAdmission = ClassMonthReport::canSeePayments($user) && self::asksAdmission();
        AuditLogger::log('report.class_students.excel', $offering, ['month' => $month, 'rows' => $rows->count()]);

        $name = Str::slug($offering->title).'-'.$month.'.xlsx';

        return response()->streamDownload(function () use ($rows, $offering, $month, $data, $seeMoney, $seePhones, $showAdmission) {
            $writer = new Writer;
            $writer->openToFile('php://output');
            $bold = (new Style)->withFontBold(true);

            $writer->addRow(Row::fromValuesWithStyle([$offering->title.' · '.Month::label($month)], $bold));
            $writer->addRow(Row::fromValues([]));

            $head = ['#', __('Student'), __('Student number'), __('Grade'), __('School')];
            if ($seePhones) {
                $head[] = __('Mobile');
            }
            if ($seeMoney) {
                array_push($head, __('Fee (LKR)'), __('Fee option'), __('Payment'), __('Receipt'), __('Paid (LKR)'));
            }
            if ($showAdmission) {
                $head[] = __('Admission');
            }
            if ($data['item']) {
                array_push($head, $data['item']->name, __('Receipt'));
            }
            if ($offering->isLive()) {
                $head[] = __('Live classes joined').' (/'.$data['live'].')';
            }
            $head[] = __('Recordings watched').' (/'.$data['lessons'].')';
            $head[] = __('Joined');
            $writer->addRow(Row::fromValuesWithStyle($head, $bold));

            foreach ($rows->values() as $i => $r) {
                $line = [$i + 1, $r['name'], $r['code'], (string) $r['grade'], (string) $r['school']];
                if ($seePhones) {
                    $line[] = (string) $r['phone'];
                }
                if ($seeMoney) {
                    array_push($line, $r['fee'], (string) $r['fee_name'], ClassMonthReport::statusLabel($r['status']), (string) $r['receipt'], $r['paid']);
                }
                if ($showAdmission) {
                    $line[] = ClassMonthReport::admissionLabel($r['admission']);
                }
                if ($data['item']) {
                    array_push($line, ['paid' => __('Paid'), 'waiting' => __('Checking slip'), 'unpaid' => __('Not paid')][$r['item']], (string) $r['item_receipt']);
                }
                if ($offering->isLive()) {
                    $line[] = $r['live'];
                }
                $line[] = $r['watched'];
                $line[] = $r['joined_on']?->timezone(config('nexora.display_timezone'))->format('Y-m-d') ?? '';
                $writer->addRow(Row::fromValues($line));
            }

            if ($seeMoney) {
                $s = $data['summary'];
                $writer->addRow(Row::fromValues([]));
                foreach ([__('Students') => $s['students'], __('Paid') => $s['paid'], __('Free') => $s['free'], __('Checking slip') => $s['waiting'],
                    __('Not paid') => $s['unpaid'], __('Collected (LKR)') => $s['collected'], __('Expected (LKR)') => $s['expected']] as $label => $value) {
                    $writer->addRow(Row::fromValuesWithStyle(['', $label, $value], $bold));
                }
            }

            $writer->close();
        }, $name, ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', 'Cache-Control' => 'private, no-store']);
    }

    /**
     * @return array{0: User, 1: string, 2: array<string, mixed>}
     */
    private function load(Request $request, Offering $offering): array
    {
        /** @var User $user */
        $user = $request->user();
        abort_unless($offering->isManageableBy($user), 404);

        $month = Month::isValid($request->query('month')) ? $request->query('month') : Month::current();
        $item = $request->filled('item') ? $offering->items()->find($request->integer('item')) : null;

        return [$user, $month, $this->report->build($offering, $month, $user, $item) + ['item' => $item, 'items' => $offering->items()->get()]];
    }

    private function group(Request $request): ?string
    {
        return in_array($request->query('status'), ['paid', 'free', 'waiting', 'unpaid'], true) ? $request->query('status') : null;
    }

    private static function asksAdmission(): bool
    {
        return app(CurrentTeacher::class)->require()->asksAdmission();
    }

    /**
     * @param  Collection<int, array<string, mixed>>  $rows
     * @return Collection<int, array<string, mixed>>
     */
    private function filter(Collection $rows, Request $request): Collection
    {
        $q = mb_strtolower(trim((string) $request->query('q')));
        $group = $this->group($request);

        return $rows
            ->when($q !== '', fn ($r) => $r->filter(fn ($row) => str_contains(mb_strtolower($row['name']), $q) || str_contains(mb_strtolower($row['code']), $q)))
            ->when($group, fn ($r) => $r->where($request->filled('item') ? 'item' : 'group', $group))
            ->values();
    }
}
