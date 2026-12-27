@php use App\Support\Money; use App\Support\Month; @endphp
<x-layouts.base :title="__('Money report').' · '.Month::label($month)" class="bg-slate-100 print:bg-white">
    <style>@page { size: A4; margin: 12mm; } @media print { .shadow-card { box-shadow: none !important; } }</style>
    <main class="mx-auto max-w-4xl px-4 py-8 print:max-w-none print:p-0">
        <div class="mb-4 flex justify-between print:hidden">
            <a href="{{ $back }}" class="text-sm font-medium text-slate-600 hover:text-slate-900">← {{ __('Back') }}</a>
            <button onclick="window.print()" class="rounded-xl bg-ink-900 px-4 py-2 text-sm font-semibold text-white hover:bg-ink-800">{{ __('Print / save as PDF') }}</button>
        </div>
        <header class="mb-6 flex items-end justify-between border-b border-slate-200 pb-4">
            <div><p class="text-lg font-semibold text-slate-900">{{ $site->display_name }}</p><p class="text-sm text-slate-600">{{ __('Money report') }} · {{ Month::label($month) }}</p></div>
            <p class="text-xs text-slate-500">{{ __('Printed :date', ['date' => now(config('nexora.display_timezone'))->format('d M Y, g:i A')]) }}</p>
        </header>
        @include('manage.expenses._tiles', ['p' => $p])
        <div class="mt-6">@include('manage.reports._body', ['p' => $p, 'month' => $month, 'actions' => false])</div>
    </main>
</x-layouts.base>
