<?php

namespace App\Http\Controllers\Manage;

use App\Http\Controllers\Controller;
use App\Models\Offering;
use App\Models\PaymentLine;
use App\Models\Receipt;
use App\Models\User;
use App\Services\Payments\Payments;
use App\Support\AuditLogger;
use App\Tenancy\CurrentTeacher;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Common\Entity\Style\Style;
use OpenSpout\Writer\XLSX\Writer;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Every receipt, newest first: filter by dates, what for, how paid, class;
 * the total of valid ones; Excel and print; void with a reason.
 */
class ReceiptController extends Controller
{
    public const KINDS = [PaymentLine::CLASS_FEE, PaymentLine::ADMISSION, PaymentLine::ITEM, PaymentLine::INCOME];

    public function __construct(private Payments $payments) {}

    public static function kindLabels(): array
    {
        return [
            PaymentLine::CLASS_FEE => __('Class fees'),
            PaymentLine::ADMISSION => __('Admission'),
            PaymentLine::ITEM => __('Class extras'),
            PaymentLine::INCOME => __('Other income'),
        ];
    }

    public function index(Request $request): View
    {
        $f = $this->filters($request);
        $query = $this->query($f);

        return view('manage.receipts.index', [
            'receipts' => (clone $query)->with(['payment.student.user', 'payment.lines.offering'])->latest('number')->paginate(30)->withQueryString(),
            'total' => (clone $query)->valid()->sum('amount'),
            'count' => (clone $query)->valid()->count(),
            'voids' => (clone $query)->whereNotNull('voided_at')->count(),
            'f' => $f,
            'classes' => Offering::query()->orderBy('title')->get(['id', 'title']),
        ]);
    }

    public function print(Request $request): View
    {
        $f = $this->filters($request);
        $query = $this->query($f);
        AuditLogger::log('report.receipts.print', null, $f);

        return view('manage.receipts.print', [
            'receipts' => (clone $query)->with(['payment.student.user', 'payment.lines.offering'])->oldest('number')->limit(2000)->get(),
            'total' => (clone $query)->valid()->sum('amount'),
            'f' => $f,
            'site' => app(CurrentTeacher::class)->require(),
            'back' => route('manage.receipts.index', array_filter($f)),
        ]);
    }

    public function export(Request $request): StreamedResponse
    {
        $f = $this->filters($request);
        $receipts = $this->query($f)->with(['payment.student.user', 'payment.lines.offering'])->oldest('number')->limit(20000)->get();
        AuditLogger::log('report.receipts.excel', null, $f + ['rows' => $receipts->count()]);

        return response()->streamDownload(function () use ($receipts, $f) {
            $writer = new Writer;
            $writer->openToFile('php://output');
            $bold = (new Style)->withFontBold(true);
            $writer->addRow(Row::fromValuesWithStyle([__('Receipts').' · '.$f['from'].' – '.$f['to']], $bold));
            $writer->addRow(Row::fromValues([]));
            $writer->addRow(Row::fromValuesWithStyle([__('Receipt'), __('Date'), __('Paid by'), __('Student number'), __('For'), __('Method'), __('Amount (LKR)'), __('Status')], $bold));

            foreach ($receipts as $r) {
                $writer->addRow(Row::fromValues([
                    $r->receipt_no, $r->issued_at->timezone(config('nexora.display_timezone'))->format('Y-m-d H:i'),
                    $r->payment->payerName(), (string) $r->payment->student?->student_code, $r->payment->summary(),
                    self::methodLabel($r->method), (float) $r->amount, $r->isVoid() ? __('VOID').': '.$r->void_reason : __('Valid'),
                ]));
            }

            $writer->addRow(Row::fromValues([]));
            $writer->addRow(Row::fromValuesWithStyle(['', '', '', '', '', __('Total (valid)'), (float) $receipts->whereNull('voided_at')->sum('amount')], $bold));
            $writer->close();
        }, 'receipts-'.$f['from'].'-'.$f['to'].'.xlsx', ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', 'Cache-Control' => 'private, no-store']);
    }

    public function void(Request $request, Receipt $receipt): RedirectResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'max:200']], ['reason.required' => __('Say why it is voided.')]);
        /** @var User $user */
        $user = $request->user();

        $this->payments->void($receipt, $data['reason'], $user);

        return redirect()->route('manage.payments.show', $receipt->payment_id)
            ->with('status', __(':no is void. Its months and extras are open to pay again.', ['no' => $receipt->receipt_no]));
    }

    public static function methodLabel(string $method): string
    {
        return match ($method) {
            'cash' => __('Cash'), 'bank' => __('Bank'), 'slip' => __('Bank slip'), default => $method,
        };
    }

    /**
     * @return array{from: string, to: string, kind: ?string, method: ?string, class: ?int, q: ?string}
     */
    private function filters(Request $request): array
    {
        $tz = config('nexora.display_timezone');
        $date = fn ($v, $default) => is_string($v) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $v) ? $v : $default;
        $from = $date($request->query('from'), CarbonImmutable::now($tz)->startOfMonth()->toDateString());
        $to = $date($request->query('to'), CarbonImmutable::now($tz)->toDateString());

        return [
            'from' => min($from, $to), 'to' => max($from, $to),
            'kind' => in_array($request->query('kind'), self::KINDS, true) ? $request->query('kind') : null,
            'method' => in_array($request->query('method'), ['cash', 'bank', 'slip'], true) ? $request->query('method') : null,
            'class' => $request->integer('class') ?: null,
            'q' => filled($request->query('q')) ? trim((string) $request->query('q')) : null,
        ];
    }

    /**
     * @return Builder<Receipt>
     */
    private function query(array $f): Builder
    {
        $tz = config('nexora.display_timezone');

        return Receipt::query()
            ->whereBetween('issued_at', [CarbonImmutable::parse($f['from'], $tz)->startOfDay()->utc(), CarbonImmutable::parse($f['to'], $tz)->endOfDay()->utc()])
            ->when($f['kind'], fn ($q) => $q->whereHas('payment.lines', fn ($l) => $l->where('kind', $f['kind'])))
            ->when($f['method'], fn ($q) => $q->where('method', $f['method']))
            ->when($f['class'], fn ($q) => $q->whereHas('payment.lines', fn ($l) => $l->where('offering_id', $f['class'])))
            ->when($f['q'], fn ($q) => $q->where(fn ($w) => $w->where('receipt_no', 'like', '%'.$f['q'].'%')
                ->orWhereHas('payment', fn ($p) => $p->where('payer_name', 'like', '%'.$f['q'].'%')
                    ->orWhereHas('student', fn ($s) => $s->where('student_code', 'like', '%'.$f['q'].'%')->orWhereHas('user', fn ($u) => $u->where('name', 'like', '%'.$f['q'].'%'))))));
    }
}
