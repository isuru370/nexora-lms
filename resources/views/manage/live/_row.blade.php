{{-- One class day in a list. --}}
<a href="{{ route('manage.live.show', $session) }}" class="flex items-center gap-4 border-b border-slate-100 px-5 py-3.5 transition last:border-0 hover:bg-slate-50 sm:px-6">
    <div class="grid w-14 shrink-0 place-items-center rounded-xl bg-slate-50 py-1.5 text-center ring-1 ring-slate-200/70">
        <span class="text-[11px] font-semibold uppercase text-slate-500">{{ $session->local()->format('M') }}</span>
        <span class="text-lg font-semibold leading-tight text-slate-900">{{ $session->local()->format('j') }}</span>
    </div>
    <div class="min-w-0 flex-1">
        <p class="truncate text-sm font-medium text-slate-900">
            {{ $session->displayTitle() }}
            @if (! empty($showClass)) <span class="text-slate-500">· {{ $session->offering->title }}</span> @endif
        </p>
        <p class="truncate text-xs text-slate-500">
            {{ $session->local()->format('l') }} · {{ $session->local()->format('g.i A') }} – {{ $session->local('ends_at')->format('g.i A') }}
            · {{ trans_choice('{0} nobody joined|{1} 1 joined|[2,*] :count joined', $session->attendances_count, ['count' => $session->attendances_count]) }}
            @if ($session->zoom_sync === 'failed') · <span class="text-red-700">{{ __('Zoom failed') }}</span>
            @elseif (! $session->zoom_join_url) · <span class="text-amber-700">{{ __('no Zoom link yet') }}</span> @endif
        </p>
    </div>
    <div class="flex shrink-0 items-center gap-2">
        @if ($session->lesson_id) <x-ui.badge color="ink"><x-ui.icon name="play" class="size-3" /> {{ __('Recording') }}</x-ui.badge> @endif
        @include('manage.live._status', ['session' => $session])
    </div>
</a>
