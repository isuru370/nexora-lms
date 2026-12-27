@php use App\Support\Money; use App\Support\Month; @endphp
<x-layouts.manage :title="__('My earnings')" :subtitle="__('Your part of what your classes collected, split when each payment came in.')">
    <div class="grid gap-6 lg:grid-cols-[1fr_20rem]">
        <div class="space-y-6">
            <form method="GET">
                <label class="inline-block">
                    <span class="text-xs font-medium text-slate-500">{{ __('Month') }}</span>
                    <select name="month" onchange="this.form.submit()" class="mt-1 block h-11 rounded-xl border-0 px-3.5 text-sm font-medium ring-1 ring-slate-200 focus:ring-2 focus:ring-ink-500">
                        @foreach ($history as $h) <option value="{{ $h['month'] }}" @selected($h['month'] === $month)>{{ Month::label($h['month']) }}</option> @endforeach
                    </select>
                </label>
            </form>

            <div class="grid grid-cols-2 gap-3">
                <div class="rounded-2xl bg-white px-4 py-3 shadow-card ring-1 ring-slate-200/70"><p class="text-xs font-medium text-slate-500">{{ __(':month earnings', ['month' => Month::name($month)]) }}</p><p class="mt-1 text-2xl font-semibold text-slate-900">{{ Money::lkr($mine['total']) }}</p></div>
                <div class="rounded-2xl bg-white px-4 py-3 shadow-card ring-1 ring-slate-200/70"><p class="text-xs font-medium text-slate-500">{{ __('Paid to you') }}</p>
                    <p @class(['mt-1 text-2xl font-semibold', 'text-emerald-700' => $mine['payout'], 'text-slate-400' => ! $mine['payout']])>{{ $mine['payout'] ? Money::lkr($mine['payout']->amount) : __('Not yet') }}</p>
                    @if ($mine['payout']) <p class="text-xs text-slate-500">{{ $mine['payout']->paid_at->timezone(config('nexora.display_timezone'))->format('d M Y') }}</p> @endif
                </div>
            </div>

            <x-ui.card :padding="false" :title="__('By class')">
                @forelse ($mine['rows'] as $r)
                    <div class="flex flex-wrap items-center gap-3 border-b border-slate-100 px-5 py-3.5 last:border-0 sm:px-6">
                        <div class="min-w-0 flex-1">
                            <p class="truncate text-sm font-medium text-slate-900">{{ $r['class']?->title }}</p>
                            <p class="text-xs text-slate-500">{{ __('Collected :fees', ['fees' => Money::lkr($r['fees'] + $r['extras'])]) }} · {{ collect($r['pcts'])->map(fn ($x) => rtrim(rtrim(number_format($x, 2), '0'), '.').'%')->implode(' / ') }} · {{ trans_choice(':count payment|:count payments', $r['payments']) }}</p>
                        </div>
                        <span class="text-sm font-semibold tabular-nums text-slate-900">{{ Money::lkr($r['amount']) }}</span>
                    </div>
                @empty
                    <x-ui.empty-state icon="wallet" :title="__('Nothing in :month yet', ['month' => Month::label($month)])" />
                @endforelse
            </x-ui.card>
        </div>

        <x-ui.card :title="__('Last 12 months')" :padding="false">
            @foreach ($history as $h)
                <a href="{{ route('manage.earnings', ['month' => $h['month']]) }}" @class(['flex items-center justify-between gap-3 border-b border-slate-100 px-5 py-2.5 text-sm last:border-0 hover:bg-slate-50', 'bg-accent-50/50' => $h['month'] === $month])>
                    <span class="text-slate-700">{{ Month::label($h['month']) }}</span>
                    <span class="flex items-center gap-2"><span class="font-medium tabular-nums text-slate-900">{{ Money::lkr($h['amount']) }}</span>
                        @if ($h['payout']) <x-ui.icon name="check-circle" class="size-4 text-emerald-600" /> @endif</span>
                </a>
            @endforeach
        </x-ui.card>
    </div>
</x-layouts.manage>
