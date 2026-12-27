{{-- Collected − teachers' income = institute income; − expenses = profit. $p from MonthProfit::for. --}}
@php
    use App\Support\Money;
    $institute = app(\App\Tenancy\CurrentTeacher::class)->require()->isInstitute();
    $tiles = array_filter([
        [__('Collected'), $p['total_income'], 'text-slate-900'],
        $institute ? [__('Teachers\' income'), $p['shares'], 'text-slate-900'] : null,
        $institute ? [__('Institute income'), $p['institute_income'], 'text-slate-900'] : null,
        [__('Expenses'), $p['total_expenses'], 'text-slate-900'],
        [$p['profit'] >= 0 ? __('Profit (left)') : __('Loss'), $p['profit'], $p['profit'] >= 0 ? 'text-emerald-700' : 'text-red-700'],
    ]);
@endphp
<div @class(['grid grid-cols-2 gap-3', 'lg:grid-cols-5' => count($tiles) === 5, 'lg:grid-cols-3' => count($tiles) === 3])>
    @foreach ($tiles as [$label, $value, $tone])
        <div class="rounded-2xl bg-white px-4 py-3 shadow-card ring-1 ring-slate-200/70">
            <p class="text-xs font-medium text-slate-500">{{ $label }}</p>
            <p class="mt-1 text-xl font-semibold tabular-nums {{ $tone }}">{{ Money::lkr($value) }}</p>
        </div>
    @endforeach
</div>
