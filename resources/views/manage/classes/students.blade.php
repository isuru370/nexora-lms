@php
    use App\Services\Reports\ClassMonthReport;
    use App\Support\Money;
    use App\Support\Month;

    $color = ['paid' => 'green', 'free' => 'blue', 'waiting' => 'amber', 'unpaid' => 'red'];
    $keep = array_filter(['month' => $month, 'q' => $q ?: null, 'status' => $group, 'item' => $item?->id]);
    $itemLabel = ['paid' => __('Paid'), 'waiting' => __('Checking slip'), 'unpaid' => __('Not paid')];
@endphp
<x-layouts.manage :title="$offering->title" :subtitle="__('Students · :month', ['month' => Month::label($month)])">
    <x-slot:actions>
        <x-ui.button :href="route('manage.classes.show', $offering)" variant="secondary" size="sm" class="hidden sm:inline-flex">{{ __('Class') }}</x-ui.button>
        <x-ui.button :href="route('manage.classes.students.print', [$offering] + $keep)" variant="secondary" size="sm" icon="receipt">{{ __('PDF') }}</x-ui.button>
        <x-ui.button :href="route('manage.classes.students.excel', [$offering] + $keep)" size="sm" icon="download">{{ __('Excel') }}</x-ui.button>
    </x-slot:actions>

    {{-- Month + search --}}
    <form method="GET" class="mb-5 flex flex-wrap items-end gap-3">
        <label class="block">
            <span class="text-xs font-medium text-slate-500">{{ __('Month') }}</span>
            <select name="month" onchange="this.form.submit()" class="mt-1 h-11 rounded-xl border-0 px-3.5 text-sm font-medium ring-1 ring-slate-200 focus:ring-2 focus:ring-ink-500">
                @foreach ($months as $m)
                    <option value="{{ $m }}" @selected($m === $month)>{{ Month::label($m) }}</option>
                @endforeach
            </select>
        </label>
        <label class="relative block min-w-0 flex-1 sm:max-w-xs">
            <span class="sr-only">{{ __('Search') }}</span>
            <x-ui.icon name="search" class="pointer-events-none absolute top-3 left-3.5 size-5 text-slate-400" />
            <input type="search" name="q" value="{{ $q }}" placeholder="{{ __('Name or student number') }}"
                   class="h-11 w-full rounded-xl border-0 pr-3.5 pl-11 text-sm ring-1 ring-slate-200 focus:ring-2 focus:ring-ink-500">
        </label>
        @if ($seeMoney && $items->isNotEmpty())
            <label class="block">
                <span class="text-xs font-medium text-slate-500">{{ __('Extra payment') }}</span>
                <select name="item" onchange="this.form.submit()" class="mt-1 h-11 rounded-xl border-0 px-3.5 text-sm ring-1 ring-slate-200 focus:ring-2 focus:ring-ink-500">
                    <option value="">{{ __('Class fee') }}</option>
                    @foreach ($items as $it)
                        <option value="{{ $it->id }}" @selected($item?->id === $it->id)>{{ $it->name }}</option>
                    @endforeach
                </select>
            </label>
        @endif
        @if ($group) <input type="hidden" name="status" value="{{ $group }}"> @endif
        <x-ui.button variant="secondary">{{ __('Search') }}</x-ui.button>
    </form>

    {{-- Summary (doubles as the filter) --}}
    <div @class(['mb-5 grid gap-3', 'grid-cols-2 sm:grid-cols-5' => $seeMoney && ! $item, 'grid-cols-2 sm:grid-cols-4' => $seeMoney && $item, 'grid-cols-2 sm:grid-cols-3' => ! $seeMoney])>
        @php
            $tiles = [[null, __('Students'), $summary['students'], 'slate']];
            if ($seeMoney) {
                $tiles[] = ['paid', __('Paid'), $summary['paid'], 'emerald'];
                $tiles[] = ['unpaid', __('Not paid'), $summary['unpaid'], 'red'];
                $tiles[] = ['waiting', __('Checking slip'), $summary['waiting'], 'amber'];
                if (! $item) {
                    $tiles[] = ['free', __('Free'), $summary['free'], 'sky'];
                }
            }
        @endphp
        @foreach ($tiles as [$key, $label, $value, $tone])
            <a href="{{ route('manage.classes.students', [$offering] + array_filter(['month' => $month, 'q' => $q ?: null, 'status' => $key, 'item' => $item?->id])) }}"
               @class(['rounded-2xl bg-white px-4 py-3 shadow-card ring-1 transition hover:shadow-float',
                   'ring-2 ring-accent-500' => $group === $key, 'ring-slate-200/70' => $group !== $key])>
                <p class="text-xs font-medium text-slate-500">{{ $label }}</p>
                <p class="mt-1 text-2xl font-semibold tabular-nums text-slate-900">{{ $value }}</p>
            </a>
        @endforeach
        @unless ($seeMoney)
            @if ($offering->isLive())
                <div class="rounded-2xl bg-white px-4 py-3 shadow-card ring-1 ring-slate-200/70"><p class="text-xs font-medium text-slate-500">{{ __('Live classes held') }}</p><p class="mt-1 text-2xl font-semibold text-slate-900">{{ $live }}</p></div>
            @endif
            <div class="rounded-2xl bg-white px-4 py-3 shadow-card ring-1 ring-slate-200/70"><p class="text-xs font-medium text-slate-500">{{ __('Recordings') }}</p><p class="mt-1 text-2xl font-semibold text-slate-900">{{ $lessons }}</p></div>
        @endunless
    </div>

    @if ($seeMoney)
        <p class="mb-4 text-sm text-slate-600">
            {{ $item ? __(':item: :got of :expected collected.', ['item' => $item->name, 'got' => Money::lkr($summary['collected']), 'expected' => Money::lkr($summary['expected'])])
                : __('Collected for :month: :got of :expected.', ['month' => Month::name($month), 'got' => Money::lkr($summary['collected']), 'expected' => Money::lkr($summary['expected'])]) }}
            @if ($offering->isLive()) · {{ __(':n live classes held', ['n' => $live]) }} @endif
            · {{ __(':n recordings', ['n' => $lessons]) }}
        </p>
    @endif

    <x-ui.card :padding="false">
        <div class="overflow-x-auto">
            <table class="w-full min-w-[44rem] text-left text-sm">
                <thead class="border-b border-slate-100 text-xs font-semibold uppercase tracking-wide text-slate-500">
                    <tr>
                        <th class="px-5 py-3 sm:px-6">{{ __('Student') }}</th>
                        @if ($seePhones) <th class="px-3 py-3">{{ __('Mobile') }}</th> @endif
                        @if ($seeMoney) <th class="px-3 py-3">{{ __('Fee') }}</th><th class="px-3 py-3">{{ Month::name($month) }}</th> @endif
                        @if ($showAdmission) <th class="px-3 py-3">{{ __('Admission') }}</th> @endif
                        @if ($item) <th class="px-3 py-3">{{ $item->name }}</th> @endif
                        @if ($offering->isLive()) <th class="px-3 py-3 text-center">{{ __('Live') }} <span class="font-normal normal-case">/ {{ $live }}</span></th> @endif
                        <th class="px-3 py-3 text-center">{{ __('Watched') }} <span class="font-normal normal-case">/ {{ $lessons }}</span></th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse ($shown as $r)
                        <tr class="hover:bg-slate-50">
                            <td class="px-5 py-3 sm:px-6">
                                <a href="{{ route('manage.students.show', $r['student_id']) }}" class="font-medium text-slate-900 hover:underline">{{ $r['name'] }}</a>
                                <p class="text-xs text-slate-500">{{ $r['code'] }}@if ($r['grade']) · {{ $r['grade'] }}@endif @if ($r['school']) · {{ $r['school'] }}@endif</p>
                            </td>
                            @if ($seePhones) <td class="px-3 py-3 whitespace-nowrap text-slate-700">{{ $r['phone'] ? \App\Support\Phone::display($r['phone']) : '—' }}</td> @endif
                            @if ($seeMoney)
                                <td class="px-3 py-3 whitespace-nowrap text-slate-700">{{ Money::lkr($r['fee']) }}@if ($r['fee_name'])<span class="block text-xs text-slate-500">{{ $r['fee_name'] }}</span>@endif</td>
                                <td class="px-3 py-3 whitespace-nowrap">
                                    <x-ui.badge :color="$color[$r['group']]">{{ ClassMonthReport::statusLabel($r['status']) }}</x-ui.badge>
                                    @if ($r['receipt']) <span class="ml-1 text-xs text-slate-500">{{ $r['receipt'] }}</span> @endif
                                </td>
                            @endif
                            @if ($showAdmission)
                                <td class="px-3 py-3 whitespace-nowrap"><x-ui.badge :color="['paid' => 'green', 'waived' => 'blue', 'due' => 'red'][$r['admission']] ?? 'slate'">{{ ClassMonthReport::admissionLabel($r['admission']) }}</x-ui.badge></td>
                            @endif
                            @if ($item)
                                <td class="px-3 py-3 whitespace-nowrap"><x-ui.badge :color="$color[$r['item']]">{{ $itemLabel[$r['item']] }}</x-ui.badge> @if ($r['item_receipt']) <span class="ml-1 text-xs text-slate-500">{{ $r['item_receipt'] }}</span> @endif</td>
                            @endif
                            @if ($offering->isLive())
                                <td class="px-3 py-3 text-center tabular-nums {{ $live && $r['live'] === 0 ? 'text-red-600' : 'text-slate-700' }}">{{ $r['live'] }}</td>
                            @endif
                            <td class="px-3 py-3 text-center tabular-nums text-slate-700">{{ $r['watched'] }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="6"><x-ui.empty-state icon="users" :title="__('No students here')" :description="$q || $group ? __('Try another search or filter.') : __('Nobody was in this class in :month.', ['month' => Month::label($month)])" /></td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </x-ui.card>
</x-layouts.manage>
