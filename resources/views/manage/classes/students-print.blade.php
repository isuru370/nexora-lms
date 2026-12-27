{{-- Printable class list for a month (print / save as PDF). --}}
@php
    use App\Services\Reports\ClassMonthReport;
    use App\Support\Money;
    use App\Support\Month;
@endphp
<x-layouts.base :title="$offering->title.' · '.Month::label($month)" class="bg-slate-100 print:bg-white">
    <style>@page { size: A4; margin: 12mm; } @media print { thead { display: table-header-group; } tr { break-inside: avoid; } }</style>
    <main class="mx-auto max-w-5xl px-4 py-8 print:max-w-none print:p-0">
        <div class="mb-4 flex justify-between print:hidden">
            <a href="{{ $back }}" class="text-sm font-medium text-slate-600 hover:text-slate-900">← {{ __('Back') }}</a>
            <button onclick="window.print()" class="rounded-xl bg-ink-900 px-4 py-2 text-sm font-semibold text-white hover:bg-ink-800">{{ __('Print / save as PDF') }}</button>
        </div>
        <article class="rounded-3xl bg-white p-8 shadow-card ring-1 ring-slate-200 print:rounded-none print:p-0 print:shadow-none print:ring-0">
            <header class="flex items-start justify-between gap-4 border-b border-slate-200 pb-5">
                <div class="flex items-center gap-3">
                    <x-ui.avatar :src="$site->logoUrl() ?? $site->photoUrl()" :initials="$site->initials()" size="lg" />
                    <div>
                        <p class="text-lg font-semibold text-slate-900">{{ $site->display_name }}</p>
                        <p class="text-sm text-slate-600">{{ $offering->title }}@if ($offering->instructor) · {{ $offering->instructor->name }}@endif</p>
                    </div>
                </div>
                <div class="text-right">
                    <p class="text-lg font-semibold text-slate-900">{{ Month::label($month) }}</p>
                    <p class="text-xs text-slate-500">{{ __('Printed :date', ['date' => now(config('nexora.display_timezone'))->format('d M Y, g:i A')]) }}</p>
                    @if ($group) <p class="text-xs text-slate-500">{{ __('Only: :what', ['what' => ['paid' => __('Paid'), 'unpaid' => __('Not paid'), 'waiting' => __('Checking slip'), 'free' => __('Free')][$group]]) }}</p> @endif
                </div>
            </header>

            <p class="mt-4 text-sm text-slate-700">
                {{ __(':n students', ['n' => $summary['students']]) }}
                @if ($seeMoney) · {{ __('Paid') }} {{ $summary['paid'] }} · {{ __('Not paid') }} {{ $summary['unpaid'] }} · {{ __('Checking slip') }} {{ $summary['waiting'] }} · {{ __('Free') }} {{ $summary['free'] }}
                    · {{ __('Collected') }} {{ Money::lkr($summary['collected']) }} / {{ Money::lkr($summary['expected']) }} @endif
                @if ($offering->isLive()) · {{ __(':n live classes held', ['n' => $live]) }} @endif
                · {{ __(':n recordings', ['n' => $lessons]) }}
            </p>

            <table class="mt-4 w-full border-collapse text-left text-[12px]">
                <thead>
                    <tr class="border-y border-slate-300 bg-slate-50 text-slate-600">
                        <th class="px-2 py-1.5">#</th>
                        <th class="px-2 py-1.5">{{ __('Student') }}</th>
                        <th class="px-2 py-1.5">{{ __('Number') }}</th>
                        <th class="px-2 py-1.5">{{ __('Grade / school') }}</th>
                        @if ($seePhones) <th class="px-2 py-1.5">{{ __('Mobile') }}</th> @endif
                        @if ($seeMoney) <th class="px-2 py-1.5 text-right">{{ __('Fee') }}</th><th class="px-2 py-1.5">{{ __('Payment') }}</th> @endif
                        @if ($showAdmission) <th class="px-2 py-1.5">{{ __('Admission') }}</th> @endif
                        @if ($item) <th class="px-2 py-1.5">{{ $item->name }}</th> @endif
                        @if ($offering->isLive()) <th class="px-2 py-1.5 text-center">{{ __('Live') }} /{{ $live }}</th> @endif
                        <th class="px-2 py-1.5 text-center">{{ __('Watched') }} /{{ $lessons }}</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($shown as $i => $r)
                        <tr class="border-b border-slate-200">
                            <td class="px-2 py-1.5 text-slate-500">{{ $i + 1 }}</td>
                            <td class="px-2 py-1.5 font-medium text-slate-900">{{ $r['name'] }}</td>
                            <td class="px-2 py-1.5 text-slate-700">{{ $r['code'] }}</td>
                            <td class="px-2 py-1.5 text-slate-700">{{ collect([$r['grade'], $r['school']])->filter()->implode(' · ') }}</td>
                            @if ($seePhones) <td class="px-2 py-1.5 whitespace-nowrap text-slate-700">{{ $r['phone'] ? \App\Support\Phone::display($r['phone']) : '' }}</td> @endif
                            @if ($seeMoney)
                                <td class="px-2 py-1.5 text-right whitespace-nowrap text-slate-700">{{ number_format((float) $r['fee']) }}</td>
                                <td class="px-2 py-1.5 whitespace-nowrap text-slate-900">{{ ClassMonthReport::statusLabel($r['status']) }}@if ($r['receipt']) · {{ $r['receipt'] }}@endif</td>
                            @endif
                            @if ($showAdmission) <td class="px-2 py-1.5">{{ ClassMonthReport::admissionLabel($r['admission']) }}</td> @endif
                            @if ($item) <td class="px-2 py-1.5 whitespace-nowrap">{{ ['paid' => __('Paid'), 'waiting' => __('Checking slip'), 'unpaid' => __('Not paid')][$r['item']] }}@if ($r['item_receipt']) · {{ $r['item_receipt'] }}@endif</td> @endif
                            @if ($offering->isLive()) <td class="px-2 py-1.5 text-center">{{ $r['live'] }}</td> @endif
                            <td class="px-2 py-1.5 text-center">{{ $r['watched'] }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </article>
    </main>
</x-layouts.base>
