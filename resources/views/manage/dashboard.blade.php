@php
    use App\Support\Money;
    use App\Support\Month;

    $can = fn (string $p) => $user->hasPermission($p);
    $attentionItems = [
        'slips' => ['receipt', __(':n slips to check'), route('manage.payments.index'), 'amber'],
        'unpaid' => ['wallet', __(':n students have not paid :month'), $unpaidClass ? route('manage.classes.students', [$unpaidClass, 'status' => 'unpaid']) : null, 'red'],
        'admission' => ['graduation', __(':n admission fees not paid'), route('manage.students.index'), 'red'],
        'recordings' => ['video', __(':n recordings to add'), $can('lessons') ? route('manage.live.index') : null, 'blue'],
    ];
    $todo = collect($attention)->filter(fn ($n) => $n > 0);
    $tone = ['amber' => 'bg-amber-50 text-amber-900 ring-amber-200', 'red' => 'bg-red-50 text-red-900 ring-red-200', 'blue' => 'bg-sky-50 text-sky-900 ring-sky-200'];
    $max = max(1, collect($trend)->map(fn ($t) => max($t['income'], $t['out']))->max() ?? 1);
@endphp
<x-layouts.manage :title="__('Dashboard')">
    <x-slot:actions>
        <x-ui.button :href="route('tenant.home')" target="_blank" variant="secondary" size="sm" icon="external" class="hidden sm:inline-flex">{{ __('View site') }}</x-ui.button>
    </x-slot:actions>

    {{-- 1. Hello --}}
    <div class="mb-6 flex flex-wrap items-end justify-between gap-3">
        <div>
            <h1 class="text-2xl font-semibold tracking-tight text-slate-900">{{ $greeting }}, {{ \Illuminate\Support\Str::of($user->name)->before(' ') }}</h1>
            <p class="mt-1 text-sm text-slate-500">{{ $today->translatedFormat('l, j F Y') }} · {{ $teacher->display_name }}</p>
        </div>
        @if ($plan)
            <a href="{{ route('manage.billing') }}" class="inline-flex items-center gap-2 rounded-full px-3 py-1.5 text-xs font-semibold ring-1 transition hover:shadow-sm
                {{ ['accent' => 'bg-accent-50 text-accent-800 ring-accent-200', 'amber' => 'bg-amber-50 text-amber-800 ring-amber-200', 'green' => 'bg-emerald-50 text-emerald-800 ring-emerald-200'][$plan['tone']] }}">
                <x-ui.icon name="sparkles" class="size-4" /> {{ $plan['text'] }}
            </a>
        @endif
    </div>

    {{-- 2. To do today --}}
    @if ($attention !== [])
        <section class="mb-6" aria-label="{{ __('To do') }}">
            @if ($todo->isEmpty())
                <div class="flex items-center gap-3 rounded-2xl bg-emerald-50 px-5 py-4 text-sm font-medium text-emerald-900 ring-1 ring-emerald-200">
                    <x-ui.icon name="check-circle" class="size-5" /> {{ $seeMoney ? __('All done for now: no slips to check and everyone has paid.') : __('Nothing waiting for you right now.') }}
                </div>
            @else
                <div class="grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
                    @foreach ($todo as $key => $n)
                        @php [$icon, $text, $href, $t] = $attentionItems[$key]; @endphp
                        <a @if ($href) href="{{ $href }}" @endif @class(['flex items-center gap-3 rounded-2xl px-4 py-3.5 ring-1 transition', $tone[$t], 'hover:shadow-card' => $href])>
                            <span class="grid size-9 shrink-0 place-items-center rounded-xl bg-white/70"><x-ui.icon :name="$icon" class="size-5" /></span>
                            <span class="min-w-0 flex-1 text-sm font-semibold">{{ __($text, ['n' => $n, 'month' => Month::name(Month::current())]) }}</span>
                            @if ($href) <x-ui.icon name="arrow-right" class="size-4 shrink-0 opacity-60" /> @endif
                        </a>
                    @endforeach
                </div>
            @endif
        </section>
    @endif

    {{-- 3. This month --}}
    <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
        <x-ui.stat :label="__('Active students')" :value="number_format($activeStudents)" :hint="$newStudents ? __('+:n new this month', ['n' => $newStudents]) : __('In a class now')" icon="users" />
        @if ($seeMoney && $thisMonth)
            <x-ui.stat :label="__('Collected in :month', ['month' => Month::name(Month::current())])" :value="Money::lkr($thisMonth['total_income'])"
                :hint="$change === null ? __('Receipts this month') : ($change >= 0 ? __('↑ :n% from last month', ['n' => $change]) : __('↓ :n% from last month', ['n' => abs($change)]))" icon="wallet" tone="accent" />
        @else
            <x-ui.stat :label="__('Classes')" :value="number_format($classesCount)" :hint="trans_choice(':count lesson|:count lessons', $lessonsCount)" icon="book" tone="accent" />
        @endif
        @if ($collectionPct !== null)
            <div class="rounded-2xl bg-white p-5 shadow-card ring-1 ring-slate-200/70">
                <p class="text-sm font-medium text-slate-500">{{ __('Class fees paid for :month', ['month' => Month::name(Month::current())]) }}</p>
                <p class="mt-2 text-2xl font-semibold tracking-tight text-slate-900">{{ $collectionPct }}%</p>
                <div class="mt-2 h-2 overflow-hidden rounded-full bg-slate-100"><div class="h-full rounded-full {{ $collectionPct >= 80 ? 'bg-emerald-500' : ($collectionPct >= 50 ? 'bg-amber-400' : 'bg-red-500') }}" style="width: {{ min(100, $collectionPct) }}%"></div></div>
                <p class="mt-1.5 text-xs text-slate-500">{{ __(':paid of :due students', ['paid' => $feesPaid, 'due' => $feesDue]) }}</p>
            </div>
        @else
            <x-ui.stat :label="__('Lessons')" :value="number_format($lessonsCount)" icon="play" />
        @endif
        @if ($seeReports && $thisMonth)
            <x-ui.stat :label="$teacher->isInstitute() ? __('Institute income · profit') : __('Profit')"
                :value="Money::lkr($thisMonth['profit'])" :hint="$teacher->isInstitute() ? __('Institute :amount, expenses :spent', ['amount' => Money::lkr($thisMonth['institute_income']), 'spent' => Money::lkr($thisMonth['total_expenses'])]) : __('Expenses :spent', ['spent' => Money::lkr($thisMonth['total_expenses'])])"
                icon="check-circle" tone="green" />
        @else
            <x-ui.stat :label="__('Live classes today')" :value="number_format($todays->count())" icon="video" tone="blue" />
        @endif
    </div>

    <div class="mt-6 grid gap-6 lg:grid-cols-3">
        {{-- 4. Today's live classes --}}
        <x-ui.card :title="__('Today')" :padding="false" class="min-w-0 lg:col-span-1">
            @if ($can('lessons'))
                <x-slot:actions><a href="{{ route('manage.live.index') }}" class="text-sm font-medium text-accent-700 hover:underline">{{ __('Live classes') }}</a></x-slot:actions>
            @endif
            @forelse ($todays as $s)
                @php $started = $s->starts_at->isPast(); $over = $s->ends_at->isPast(); @endphp
                <div class="flex items-center gap-3 border-b border-slate-100 px-5 py-3.5 last:border-0 sm:px-6">
                    <div class="w-16 shrink-0 text-sm font-semibold tabular-nums {{ $over ? 'text-slate-400' : 'text-slate-900' }}">{{ $s->starts_at->timezone(config('nexora.display_timezone'))->format('g:i A') }}</div>
                    <div class="min-w-0 flex-1">
                        <p class="truncate text-sm font-medium {{ $over ? 'text-slate-500' : 'text-slate-900' }}">{{ $s->offering?->title }}</p>
                        <p class="truncate text-xs text-slate-500">{{ $s->offering?->instructor?->name ?? $teacher->display_name }}</p>
                    </div>
                    @if (! $over && $can('lessons'))
                        <x-ui.button :href="route('manage.live.start', $s)" target="_blank" size="sm" :variant="$started ? 'primary' : 'secondary'" icon="video">{{ __('Start') }}</x-ui.button>
                    @elseif ($over)
                        <x-ui.badge>{{ __('Done') }}</x-ui.badge>
                    @endif
                </div>
            @empty
                <div class="px-5 py-6 text-sm text-slate-500 sm:px-6">
                    {{ __('No live classes today.') }}
                    @if ($next)
                        <p class="mt-2 text-slate-700">{{ __('Next: :class, :when', ['class' => $next->offering?->title, 'when' => $next->starts_at->timezone(config('nexora.display_timezone'))->translatedFormat('D j M, g:i A')]) }}</p>
                    @endif
                </div>
            @endforelse
        </x-ui.card>

        {{-- 5. Six months --}}
        @if ($trend !== [])
            <x-ui.card class="min-w-0 lg:col-span-2" :title="__('Last 6 months')">
                <x-slot:actions><a href="{{ route('manage.reports.index') }}" class="text-sm font-medium text-accent-700 hover:underline">{{ __('Money report') }}</a></x-slot:actions>
                <div class="flex h-40 items-end gap-3" role="img" aria-label="{{ __('Collected and money out, month by month') }}">
                    @foreach ($trend as $t)
                        <a href="{{ route('manage.reports.index', ['month' => $t['month']]) }}" class="group flex h-full min-w-0 flex-1 flex-col justify-end"
                           title="{{ Month::label($t['month']) }}: {{ __('Collected') }} {{ Money::lkr($t['income']) }} · {{ __('Out') }} {{ Money::lkr($t['out']) }}">
                            <div class="flex h-full items-end justify-center gap-1">
                                <span class="w-1/2 max-w-6 rounded-t bg-accent-600 group-hover:bg-accent-700" style="height: {{ round($t['income'] / $max * 100, 1) }}%"></span>
                                <span class="w-1/2 max-w-6 rounded-t bg-slate-300 group-hover:bg-slate-400" style="height: {{ round($t['out'] / $max * 100, 1) }}%"></span>
                            </div>
                            <span class="mt-1.5 text-center text-xs text-slate-500">{{ \Carbon\CarbonImmutable::createFromFormat('!Y-m', $t['month'])->format('M') }}</span>
                        </a>
                    @endforeach
                </div>
                <div class="mt-3 flex gap-4 text-xs text-slate-600">
                    <span class="inline-flex items-center gap-1.5"><span class="size-2.5 rounded-sm bg-accent-600"></span>{{ __('Collected') }}</span>
                    <span class="inline-flex items-center gap-1.5"><span class="size-2.5 rounded-sm bg-slate-300"></span>{{ $teacher->isInstitute() ? __('Teachers + expenses') : __('Expenses') }}</span>
                </div>
            </x-ui.card>
        @else
            {{-- Quick start, when there is no money view --}}
            <x-ui.card class="min-w-0 lg:col-span-2" :title="__('Quick actions')">
                @include('manage.partials.quick-actions')
            </x-ui.card>
        @endif
    </div>

    {{-- 6. Classes --}}
    <x-ui.card class="mt-6 min-w-0" :title="__('Classes')" :padding="false">
        <x-slot:actions><a href="{{ route('manage.classes.index') }}" class="text-sm font-medium text-accent-700 hover:underline">{{ __('All classes') }}</a></x-slot:actions>
        @if ($classes->isEmpty())
            <x-ui.empty-state icon="book" :title="__('No classes yet')" :description="__('Create a class, add its fee and schedule, and share your site.')">
                @if ($can('lessons')) <x-ui.button :href="route('manage.classes.create')" icon="plus">{{ __('New class') }}</x-ui.button> @endif
            </x-ui.empty-state>
        @else
            <div class="overflow-x-auto">
                <table class="w-full min-w-[36rem] text-left text-sm">
                    <thead class="border-b border-slate-100 text-xs font-semibold uppercase tracking-wide text-slate-500">
                        <tr>
                            <th class="px-5 py-3 sm:px-6">{{ __('Class') }}</th>
                            <th class="px-3 py-3 text-right">{{ __('Students') }}</th>
                            @if ($seePaid) <th class="px-3 py-3">{{ __('Paid :month', ['month' => Month::name(Month::current())]) }}</th> @endif
                            @if ($seeMoney) <th class="px-3 py-3 text-right">{{ __('Collected') }}</th> @endif
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @foreach ($classes as $c)
                            @php $href = $can('students') ? route('manage.classes.students', $c['class']) : route('manage.classes.show', $c['class']); @endphp
                            <tr class="cursor-pointer hover:bg-slate-50" onclick="location.href='{{ $href }}'">
                                <td class="px-5 py-3 sm:px-6">
                                    <a href="{{ $href }}" class="font-medium text-slate-900 hover:underline">{{ $c['class']->title }}</a>
                                    <span class="block text-xs text-slate-500">{{ $c['class']->instructor?->name ?? $c['class']->subject }}@unless ($c['class']->is_published) · {{ __('draft') }}@endunless</span>
                                </td>
                                <td class="px-3 py-3 text-right tabular-nums text-slate-700">{{ $c['students'] }}</td>
                                @if ($seePaid)
                                    <td class="px-3 py-3">
                                        @if ($c['paid_pct'] !== null)
                                            <div class="flex items-center gap-2">
                                                <div class="h-1.5 w-20 overflow-hidden rounded-full bg-slate-100"><div class="h-full rounded-full {{ $c['paid_pct'] >= 80 ? 'bg-emerald-500' : ($c['paid_pct'] >= 50 ? 'bg-amber-400' : 'bg-red-500') }}" style="width: {{ $c['paid_pct'] }}%"></div></div>
                                                <span class="text-xs tabular-nums text-slate-600">{{ $c['paid_pct'] }}%</span>
                                            </div>
                                        @else
                                            <span class="text-xs text-slate-400">—</span>
                                        @endif
                                    </td>
                                @endif
                                @if ($seeMoney) <td class="px-3 py-3 text-right tabular-nums text-slate-700">{{ Money::lkr($c['collected']) }}</td> @endif
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </x-ui.card>

    {{-- 7. New --}}
    <div class="mt-6 grid gap-6 lg:grid-cols-2">
        @if ($seeMoney)
            <x-ui.card :title="__('Latest receipts')" :padding="false" class="min-w-0">
                <x-slot:actions><a href="{{ route('manage.receipts.index') }}" class="text-sm font-medium text-accent-700 hover:underline">{{ __('All receipts') }}</a></x-slot:actions>
                @forelse ($receipts as $r)
                    <a href="{{ route('manage.payments.show', $r->payment_id) }}" class="flex items-center gap-3 border-b border-slate-100 px-5 py-3 last:border-0 hover:bg-slate-50 sm:px-6">
                        <span @class(['w-24 shrink-0 font-mono text-xs font-semibold', 'text-slate-900' => ! $r->isVoid(), 'text-slate-400 line-through' => $r->isVoid()])>{{ $r->receipt_no }}</span>
                        <span class="min-w-0 flex-1 truncate text-sm text-slate-700">{{ $r->payment->payerName() }}</span>
                        <span class="text-xs text-slate-500">{{ $r->issued_at->timezone(config('nexora.display_timezone'))->format('j M') }}</span>
                        <span class="w-24 text-right text-sm font-medium tabular-nums text-slate-900">{{ $r->amountLabel() }}</span>
                    </a>
                @empty
                    <x-ui.empty-state icon="receipt" :title="__('No receipts yet')" />
                @endforelse
            </x-ui.card>
        @endif

        <x-ui.card :title="__('Newest students')" :padding="false" @class(['min-w-0', 'lg:col-span-2' => ! $seeMoney])>
                @if ($can('students'))
                    <x-slot:actions><a href="{{ route('manage.students.index') }}" class="text-sm font-medium text-accent-700 hover:underline">{{ __('All students') }}</a></x-slot:actions>
                @endif
                @forelse ($latestStudents as $student)
                    <a @if ($can('students')) href="{{ route('manage.students.show', $student) }}" @endif class="flex items-center gap-3 border-b border-slate-100 px-5 py-3 last:border-0 hover:bg-slate-50 sm:px-6">
                        <x-ui.avatar :src="$student->user->photoUrl()" :initials="$student->user->initials()" size="sm" />
                        <span class="min-w-0 flex-1">
                            <span class="block truncate text-sm font-medium text-slate-900">{{ $student->user->name }}</span>
                            <span class="block truncate text-xs text-slate-500">{{ $student->student_code }}@if ($student->grade) · {{ $student->grade }}@endif</span>
                        </span>
                        <span class="text-xs text-slate-500">{{ $student->created_at->timezone(config('nexora.display_timezone'))->format('j M') }}</span>
                    </a>
                @empty
                    <x-ui.empty-state icon="users" :title="__('No students yet')" :description="__('Share your site link. Students register there and appear here.')" />
                @endforelse
        </x-ui.card>
    </div>

    {{-- 8. Quick actions --}}
    @if ($trend !== [])
        <x-ui.card class="mt-6" :title="__('Quick actions')">
            @include('manage.partials.quick-actions')
        </x-ui.card>
    @endif
</x-layouts.manage>
