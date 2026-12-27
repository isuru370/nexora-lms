@php use App\Http\Controllers\Manage\ReceiptController; use App\Support\Money; @endphp
<x-layouts.base :title="__('Receipts').' '.$f['from'].' – '.$f['to']" class="bg-slate-100 print:bg-white">
    <style>@page { size: A4; margin: 12mm; } @media print { thead { display: table-header-group; } tr { break-inside: avoid; } }</style>
    <main class="mx-auto max-w-5xl px-4 py-8 print:max-w-none print:p-0">
        <div class="mb-4 flex justify-between print:hidden">
            <a href="{{ $back }}" class="text-sm font-medium text-slate-600 hover:text-slate-900">← {{ __('Back') }}</a>
            <button onclick="window.print()" class="rounded-xl bg-ink-900 px-4 py-2 text-sm font-semibold text-white hover:bg-ink-800">{{ __('Print / save as PDF') }}</button>
        </div>
        <article class="rounded-3xl bg-white p-8 shadow-card ring-1 ring-slate-200 print:rounded-none print:p-0 print:shadow-none print:ring-0">
            <header class="flex items-start justify-between gap-4 border-b border-slate-200 pb-5">
                <div>
                    <p class="text-lg font-semibold text-slate-900">{{ $site->display_name }}</p>
                    <p class="text-sm text-slate-600">{{ __('Receipts') }} · {{ $f['from'] }} – {{ $f['to'] }}@if ($f['kind']) · {{ ReceiptController::kindLabels()[$f['kind']] }}@endif</p>
                </div>
                <div class="text-right"><p class="text-xs text-slate-500">{{ __('Total (valid)') }}</p><p class="text-xl font-semibold text-slate-900">{{ Money::lkr($total) }}</p></div>
            </header>
            <table class="mt-4 w-full border-collapse text-left text-[12px]">
                <thead><tr class="border-y border-slate-300 bg-slate-50 text-slate-600">
                    <th class="px-2 py-1.5">{{ __('Receipt') }}</th><th class="px-2 py-1.5">{{ __('Date') }}</th><th class="px-2 py-1.5">{{ __('Paid by') }}</th>
                    <th class="px-2 py-1.5">{{ __('For') }}</th><th class="px-2 py-1.5">{{ __('Method') }}</th><th class="px-2 py-1.5 text-right">{{ __('Amount') }}</th>
                </tr></thead>
                <tbody>
                    @foreach ($receipts as $r)
                        <tr @class(['border-b border-slate-200', 'text-slate-400 line-through' => $r->isVoid()])>
                            <td class="px-2 py-1.5 font-mono whitespace-nowrap">{{ $r->receipt_no }}@if ($r->isVoid()) <span class="no-underline">VOID</span>@endif</td>
                            <td class="px-2 py-1.5 whitespace-nowrap">{{ $r->issued_at->timezone(config('nexora.display_timezone'))->format('Y-m-d') }}</td>
                            <td class="px-2 py-1.5">{{ $r->payment->payerName() }}@if ($r->payment->student) · {{ $r->payment->student->student_code }}@endif</td>
                            <td class="px-2 py-1.5">{{ $r->payment->summary() }}</td>
                            <td class="px-2 py-1.5">{{ ReceiptController::methodLabel($r->method) }}</td>
                            <td class="px-2 py-1.5 text-right whitespace-nowrap">{{ number_format((float) $r->amount, 2) }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </article>
    </main>
</x-layouts.base>
