{{-- Income − teachers' shares − expenses = what is left, for $p (MonthProfit::for). --}}
@php use App\Support\Money; @endphp
<div class="grid grid-cols-2 gap-3 lg:grid-cols-4">
    @foreach ([
        [__('Income'), $p['total_income'], 'text-slate-900'],
        [__('Teachers\' shares'), $p['shares'], 'text-slate-900'],
        [__('Expenses'), $p['total_expenses'], 'text-slate-900'],
        [$p['profit'] >= 0 ? __('Profit (left)') : __('Loss'), $p['profit'], $p['profit'] >= 0 ? 'text-emerald-700' : 'text-red-700'],
    ] as [$label, $value, $tone])
        <div class="rounded-2xl bg-white px-4 py-3 shadow-card ring-1 ring-slate-200/70">
            <p class="text-xs font-medium text-slate-500">{{ $label }}</p>
            <p class="mt-1 text-xl font-semibold tabular-nums {{ $tone }}">{{ Money::lkr($value) }}</p>
        </div>
    @endforeach
</div>
