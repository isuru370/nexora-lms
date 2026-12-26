{{-- One class day in a list, with its quick actions. --}}
@php
    $status = $session->status();
    $canRecord = $session->canHaveRecording();
@endphp
<div class="flex flex-wrap items-center gap-x-4 gap-y-1 border-b border-slate-100 px-5 py-3.5 last:border-0 sm:flex-nowrap sm:px-6 {{ $session->cancelled_at && ! $session->lesson_id ? 'bg-slate-50/60' : '' }}">
    <a href="{{ route('manage.live.show', $session) }}" class="flex min-w-0 flex-1 items-center gap-4 rounded-xl focus-visible:outline-2 focus-visible:outline-accent-500">
        <div class="grid w-14 shrink-0 place-items-center rounded-xl bg-slate-50 py-1.5 text-center ring-1 ring-slate-200/70">
            <span class="text-[11px] font-semibold uppercase text-slate-500">{{ $session->local()->format('M') }}</span>
            <span class="text-lg font-semibold leading-tight text-slate-900">{{ $session->local()->format('j') }}</span>
        </div>
        <div class="min-w-0 flex-1">
            <p class="truncate text-sm font-medium text-slate-900 hover:underline">
                {{ $session->displayTitle() }}
                @if (! empty($showClass) && $session->title) <span class="text-slate-500">· {{ $session->offering->title }}</span> @endif
            </p>
            <p class="truncate text-xs text-slate-500">
                {{ $session->local()->format('D') }} · {{ $session->local()->format('g.i A') }} – {{ $session->local('ends_at')->format('g.i A') }}
                @if ($session->starts_at->isPast()) · {{ trans_choice('{0} nobody joined|{1} 1 joined|[2,*] :count joined', $session->attendances_count, ['count' => $session->attendances_count]) }} @endif
                @if (! $session->cancelled_at && ! $session->isOver())
                    @if ($session->zoom_sync === 'failed') · <span class="text-red-700">{{ __('Zoom failed') }}</span>
                    @elseif (! $session->zoom_join_url) · <span class="text-amber-700">{{ __('no Zoom link yet') }}</span> @endif
                @endif
            </p>
        </div>
    </a>

    <div class="flex shrink-0 items-center gap-2 max-sm:-mt-1 max-sm:w-full max-sm:pl-[4.5rem]">
        @include('manage.live._status', ['session' => $session])

        @if ($session->canStart())
            <x-ui.button :href="route('manage.live.start', $session)" size="sm" icon="video" target="_blank" rel="noopener">{{ __('Start') }}</x-ui.button>
        @endif

        @if ($canRecord)
            <x-ui.button :href="route('manage.live.show', $session).'#recording'" :variant="$session->lesson_id ? 'ghost' : 'secondary'" size="sm" icon="play">
                {{ $session->lesson_id ? __('Video') : __('Add video') }}
            </x-ui.button>
        @endif

        @if (! $session->cancelled_at && ! $session->isOver())
            <x-ui.button :href="route('manage.live.day.edit', $session)" variant="ghost" size="sm" icon="settings" :title="__('Edit this day')"><span class="sr-only">{{ __('Edit this day') }}</span></x-ui.button>
            <form method="POST" action="{{ route('manage.live.cancel', $session) }}" onsubmit="return confirm(@js(__('Cancel this class day? Students see it as cancelled.')))">
                @csrf @method('PUT')
                <x-ui.button variant="ghost" size="sm" icon="x" class="text-red-600 hover:bg-red-50" :title="__('Cancel this day')"><span class="sr-only">{{ __('Cancel this day') }}</span></x-ui.button>
            </form>
        @endif
    </div>
</div>
