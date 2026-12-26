{{-- The price list from the Super Admin's tiers. $pricing: PlatformSetting::pricing() --}}
@php
    $tiers = $pricing['tiers'];
    $off = (int) $pricing['yearly_discount'];
@endphp
<div class="overflow-x-auto rounded-xl ring-1 ring-slate-200">
    <table class="min-w-full text-sm">
        <thead class="bg-slate-50 text-left text-xs font-semibold uppercase tracking-wide text-slate-500">
            <tr>
                <th class="px-4 py-2.5">{{ __('Active students') }}</th>
                <th class="px-4 py-2.5 text-right">{{ __('Monthly') }}</th>
                <th class="px-4 py-2.5 text-right">{{ __('Yearly') }} @if ($off) <span class="normal-case text-emerald-700">({{ $off }}% {{ __('off') }})</span> @endif</th>
            </tr>
        </thead>
        <tbody class="divide-y divide-slate-100">
            @foreach ($tiers as $i => $tier)
                @php
                    $next = $tiers[$i + 1]['from'] ?? null;
                    $range = $next ? ($i === 0 ? __('Up to :to', ['to' => $next - 1]) : $tier['from'].' – '.($next - 1)) : __(':from or more', ['from' => $tier['from']]);
                @endphp
                <tr>
                    <td class="px-4 py-2.5 font-medium text-slate-900">{{ $range }}</td>
                    <td class="whitespace-nowrap px-4 py-2.5 text-right tabular-nums">{{ \App\Support\Money::lkr($tier['price']) }}</td>
                    <td class="whitespace-nowrap px-4 py-2.5 text-right tabular-nums">{{ \App\Support\Money::lkr(round($tier['price'] * 12 * (100 - $off) / 100)) }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>
</div>
<p class="mt-2 text-xs text-slate-500">{{ __('Active students: students in at least one class, on the day the bill is made. The first :days days are free.', ['days' => $pricing['trial_days']]) }}</p>
