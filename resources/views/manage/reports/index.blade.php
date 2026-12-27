@php use App\Support\Money; use App\Support\Month; $max = max(1, collect($trend)->map(fn ($t) => max($t['income'], $t['out']))->max()); @endphp
<x-layouts.manage :title="__('Money report')" :subtitle="__(':month · by the day money came in', ['month' => Month::label($month)])">
    <x-slot:actions>
        <x-ui.button :href="route('manage.expenses.index', ['month' => $month])" variant="secondary" size="sm" icon="wallet">{{ __('Expenses') }}</x-ui.button>
        <x-ui.button :href="route('manage.reports.print', ['month' => $month])" variant="secondary" size="sm" icon="receipt">{{ __('PDF') }}</x-ui.button>
        <x-ui.button :href="route('manage.reports.excel', ['month' => $month])" size="sm" icon="download">{{ __('Excel') }}</x-ui.button>
    </x-slot:actions>

    <form method="GET" class="mb-5">
        <label class="inline-block">
            <span class="text-xs font-medium text-slate-500">{{ __('Month') }}</span>
            <select name="month" onchange="this.form.submit()" class="mt-1 block h-11 rounded-xl border-0 px-3.5 text-sm font-medium ring-1 ring-slate-200 focus:ring-2 focus:ring-ink-500">
                @foreach ($months as $m) <option value="{{ $m }}" @selected($m === $month)>{{ Month::label($m) }}</option> @endforeach
            </select>
        </label>
    </form>

    @include('manage.expenses._tiles', ['p' => $p])

    <x-ui.card class="mt-6" :title="__('Last 12 months')">
        <div class="flex h-48 items-end gap-2" role="img" aria-label="{{ __('Income and money out, month by month') }}">
            @foreach ($trend as $t)
                <a href="{{ route('manage.reports.index', ['month' => $t['month']]) }}" class="group flex h-full min-w-0 flex-1 flex-col justify-end"
                   title="{{ Month::label($t['month']) }}: {{ __('Income') }} {{ Money::lkr($t['income']) }} · {{ __('Out') }} {{ Money::lkr($t['out']) }} · {{ __('Profit') }} {{ Money::lkr($t['profit']) }}">
                    <div class="flex h-full items-end justify-center gap-0.5">
                        <span class="w-1/2 max-w-4 rounded-t bg-accent-600 group-hover:bg-accent-700" style="height: {{ round($t['income'] / $max * 100, 1) }}%"></span>
                        <span class="w-1/2 max-w-4 rounded-t bg-slate-300 group-hover:bg-slate-400" style="height: {{ round($t['out'] / $max * 100, 1) }}%"></span>
                    </div>
                    <span @class(['mt-1.5 truncate text-center text-[11px]', 'font-semibold text-slate-900' => $t['month'] === $month, 'text-slate-500' => $t['month'] !== $month])>{{ \Carbon\CarbonImmutable::createFromFormat('!Y-m', $t['month'])->format('M') }}</span>
                </a>
            @endforeach
        </div>
        <div class="mt-3 flex gap-4 text-xs text-slate-600">
            <span class="inline-flex items-center gap-1.5"><span class="size-2.5 rounded-sm bg-accent-600"></span>{{ __('Income') }}</span>
            <span class="inline-flex items-center gap-1.5"><span class="size-2.5 rounded-sm bg-slate-300"></span>{{ __('Shares + expenses') }}</span>
        </div>
    </x-ui.card>

    <div class="mt-6">@include('manage.reports._body', ['p' => $p, 'month' => $month, 'actions' => true])</div>
</x-layouts.manage>
