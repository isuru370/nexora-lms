<x-layouts.manage :title="__('Live classes')" :subtitle="$offering->title">
    <x-slot:actions>
        <x-ui.button :href="route('manage.live.day.create', $offering)" variant="secondary" size="sm" icon="plus">{{ __('One day') }}</x-ui.button>
        <x-ui.button :href="route('manage.live.series.create', $offering)" size="sm" icon="calendar">{{ __('New schedule') }}</x-ui.button>
    </x-slot:actions>

    <div class="space-y-6">
        @if ($series->isNotEmpty())
            <x-ui.card :title="__('Schedules')" :padding="false">
                @foreach ($series as $s)
                    <div class="flex flex-wrap items-center gap-3 border-b border-slate-100 px-5 py-3.5 last:border-0 sm:px-6">
                        <div class="min-w-0 flex-1">
                            <p class="text-sm font-medium text-slate-900">{{ $s->weekdaysLabel() }} · {{ \Carbon\Carbon::parse($s->start_time)->format('g.i A') }} – {{ \Carbon\Carbon::parse($s->end_time)->format('g.i A') }}</p>
                            <p class="text-xs text-slate-500">{{ $s->starts_on->toFormattedDateString() }} → {{ $s->ends_on->toFormattedDateString() }} · {{ trans_choice('{1} 1 day|[2,*] :count days', $s->sessions_count, ['count' => $s->sessions_count]) }}</p>
                        </div>
                        <x-ui.button :href="route('manage.live.series.edit', $s)" variant="secondary" size="sm">{{ __('Edit schedule') }}</x-ui.button>
                    </div>
                @endforeach
            </x-ui.card>
        @endif

        <div class="flex gap-2">
            <x-ui.button :href="route('manage.live.class', $offering)" size="sm" :variant="$past ? 'ghost' : 'secondary'">{{ __('Coming up') }}</x-ui.button>
            <x-ui.button :href="route('manage.live.class', [$offering, 'show' => 'past'])" size="sm" :variant="$past ? 'secondary' : 'ghost'">{{ __('Past') }}</x-ui.button>
        </div>

        <x-ui.card :padding="false">
            @forelse ($sessions as $session)
                @include('manage.live._row', ['session' => $session])
            @empty
                <x-ui.empty-state icon="calendar" :title="$past ? __('No past class days') : __('No class days coming up')"
                    :description="$past ? null : __('Make a schedule: e.g. every Friday 8.00 – 12.00 from January to November.')" />
            @endforelse
        </x-ui.card>

        @if ($sessions->hasPages())
            <div>{{ $sessions->links() }}</div>
        @endif
    </div>
</x-layouts.manage>
