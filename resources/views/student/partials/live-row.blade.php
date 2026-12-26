@php
    /** @var \App\Models\LiveSession $s */
    $s = $item['session'];
@endphp
<div class="flex flex-wrap items-center gap-4 border-b border-slate-100 px-5 py-4 last:border-0 sm:px-6 {{ $s->cancelled_at ? 'opacity-60' : '' }}">
    <div class="grid w-14 shrink-0 place-items-center rounded-xl bg-slate-50 py-1.5 text-center ring-1 ring-slate-200/70">
        <span class="text-[11px] font-semibold uppercase text-slate-500">{{ $s->local()->format('M') }}</span>
        <span class="text-lg font-semibold leading-tight text-slate-900">{{ $s->local()->format('j') }}</span>
    </div>
    <div class="min-w-0 flex-1">
        <p class="truncate text-sm font-semibold text-slate-900">{{ $s->offering->title }}</p>
        <p class="truncate text-xs text-slate-500">
            {{ $s->local()->format('l') }} · {{ $s->local()->format('g.i A') }} – {{ $s->local('ends_at')->format('g.i A') }}
            @if ($s->title) · {{ $s->title }} @endif
        </p>
        @if ($s->cancelled_at)
            <p class="mt-1 text-xs font-medium text-red-600">{{ __('Cancelled') }}@if ($s->cancel_reason): {{ $s->cancel_reason }}@endif</p>
        @elseif (! $item['allowed'])
            <p class="mt-1 text-xs text-amber-700">{{ $item['message'] }}</p>
        @endif
    </div>
    <div class="shrink-0">
        @if ($s->cancelled_at && $s->lesson_id)
            <x-ui.button :href="route('tenant.lessons.show', $s->lesson_id)" variant="secondary" size="sm" icon="play">{{ __('Watch video') }}</x-ui.button>
        @elseif ($s->cancelled_at)
            <x-ui.badge>{{ __('Cancelled') }}</x-ui.badge>
        @elseif ($item['joinable'] && $item['allowed'])
            <x-ui.button :href="route('student.live.join', $s)" variant="brand" size="sm" icon="video">{{ __('Join Zoom') }}</x-ui.button>
        @elseif (! $item['allowed'])
            <x-ui.button :href="route('tenant.offerings.show', $s->offering)" variant="secondary" size="sm">{{ __('Pay to join') }}</x-ui.button>
        @else
            <span class="text-xs text-slate-500">{{ __('Join opens :minutes min before', ['minutes' => \App\Models\LiveSession::JOIN_EARLY_MINUTES]) }}</span>
        @endif
    </div>
</div>
