{{-- The month's breakdown, on the page and when printed. $p, $month, $actions (bool). --}}
@php use App\Support\Money; use App\Support\Month; $actions ??= false; @endphp
<div class="grid gap-6 lg:grid-cols-2 print:grid-cols-2">
    <x-ui.card :title="__('Income')" :padding="false">
        <dl class="divide-y divide-slate-100 text-sm">
            @foreach ([__('Class fees') => $p['income']['class_fees'], __('Admission') => $p['income']['admission'], __('Class extras') => $p['income']['extras']] as $label => $value)
                <div class="flex justify-between px-5 py-3 sm:px-6"><dt class="text-slate-600">{{ $label }}</dt><dd class="font-medium tabular-nums text-slate-900">{{ Money::lkr($value) }}</dd></div>
            @endforeach
            @foreach ($p['other_by_type'] as $o)
                <div class="flex justify-between px-5 py-3 sm:px-6"><dt class="text-slate-600">{{ __('Other') }}: {{ $o['name'] }}</dt><dd class="font-medium tabular-nums text-slate-900">{{ Money::lkr($o['amount']) }}</dd></div>
            @endforeach
            <div class="flex justify-between bg-slate-50 px-5 py-3 sm:px-6"><dt class="font-semibold text-slate-900">{{ __('Total income') }}</dt><dd class="font-semibold tabular-nums text-slate-900">{{ Money::lkr($p['total_income']) }}</dd></div>
        </dl>
    </x-ui.card>

    <x-ui.card :title="__('Expenses')" :padding="false">
        <dl class="divide-y divide-slate-100 text-sm">
            @forelse ($p['expenses'] as $e)
                <div class="flex justify-between px-5 py-3 sm:px-6"><dt class="text-slate-600">{{ $e['name'] }} <span class="text-xs text-slate-400">×{{ $e['count'] }}</span></dt><dd class="font-medium tabular-nums text-slate-900">{{ Money::lkr($e['amount']) }}</dd></div>
            @empty
                <p class="px-5 py-3 text-sm text-slate-500 sm:px-6">{{ __('No expenses.') }}</p>
            @endforelse
            <div class="flex justify-between bg-slate-50 px-5 py-3 sm:px-6"><dt class="font-semibold text-slate-900">{{ __('Total expenses') }}</dt><dd class="font-semibold tabular-nums text-slate-900">{{ Money::lkr($p['total_expenses']) }}</dd></div>
        </dl>
    </x-ui.card>
</div>

<x-ui.card class="mt-6" :title="__('By class')" :description="__('A teacher\'s share is their % of the class fees (set on the class).')" :padding="false">
    <div class="overflow-x-auto">
        <table class="w-full min-w-[40rem] text-left text-sm">
            <thead class="border-b border-slate-100 text-xs font-semibold uppercase tracking-wide text-slate-500">
                <tr><th class="px-5 py-3 sm:px-6">{{ __('Class') }}</th><th class="px-3 py-3 text-right">{{ __('Fees') }}</th><th class="px-3 py-3 text-right">{{ __('Extras') }}</th>
                    <th class="px-3 py-3 text-right">{{ __('Share') }}</th><th class="px-3 py-3">{{ __('Teacher') }}</th></tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
                @forelse ($p['classes'] as $c)
                    <tr>
                        <td class="px-5 py-3 sm:px-6"><span class="font-medium text-slate-900">{{ $c['class']?->title ?? '—' }}</span>@if ($c['class']?->instructor)<span class="block text-xs text-slate-500">{{ $c['class']->instructor->name }}</span>@endif</td>
                        <td class="px-3 py-3 text-right tabular-nums">{{ Money::lkr($c['fees']) }}</td>
                        <td class="px-3 py-3 text-right tabular-nums">{{ Money::lkr($c['extras']) }}</td>
                        <td class="px-3 py-3 text-right tabular-nums">@if ($c['pct'] > 0){{ Money::lkr($c['share']) }} <span class="block text-xs text-slate-500">{{ rtrim(rtrim(number_format($c['pct'], 2), '0'), '.') }}%</span>@else — @endif</td>
                        <td class="px-3 py-3 whitespace-nowrap">
                            @if ($c['share'] > 0)
                                @if ($c['payout'])
                                    <span class="inline-flex items-center gap-1 text-xs font-semibold text-emerald-700"><x-ui.icon name="check-circle" class="size-4" />{{ __('Paid :date', ['date' => $c['payout']->paid_at->timezone(config('nexora.display_timezone'))->format('d M')]) }}</span>
                                    @if ($actions)
                                        <form method="POST" action="{{ route('manage.reports.unpayout', $c['class']) }}" class="inline print:hidden">@csrf @method('DELETE')<input type="hidden" name="month" value="{{ $month }}">
                                            <button class="ml-2 text-xs text-slate-500 hover:text-red-600">{{ __('Undo') }}</button></form>
                                    @endif
                                @elseif ($actions)
                                    <form method="POST" action="{{ route('manage.reports.payout', $c['class']) }}" class="print:hidden">@csrf <input type="hidden" name="month" value="{{ $month }}">
                                        <x-ui.button size="sm" variant="secondary" icon="check">{{ __('Mark paid') }}</x-ui.button></form>
                                @else
                                    <span class="text-xs text-slate-500">{{ __('Not paid') }}</span>
                                @endif
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="5" class="px-5 py-4 text-sm text-slate-500 sm:px-6">{{ __('No class income in :month.', ['month' => Month::label($month)]) }}</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</x-ui.card>
