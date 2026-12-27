<x-layouts.manage :title="__('Announcements')" :subtitle="__('Messages students see on their home page and under the bell.')">
    <x-slot:actions>
        <x-ui.button :href="route('manage.announcements.create')" icon="plus" size="sm">{{ __('New announcement') }}</x-ui.button>
    </x-slot:actions>

    <x-ui.card :padding="false">
        @forelse ($announcements as $a)
            @php $s = $stats[$a->id]; @endphp
            <a href="{{ route('manage.announcements.show', $a) }}" class="flex flex-wrap items-center gap-4 border-b border-slate-100 px-5 py-4 transition last:border-0 hover:bg-slate-50 sm:px-6">
                <span class="grid size-10 shrink-0 place-items-center rounded-xl bg-accent-50 text-accent-700 ring-1 ring-accent-100">
                    <x-ui.icon :name="$a->is_pinned ? 'pin' : 'megaphone'" class="size-5" />
                </span>
                <div class="min-w-0 flex-1">
                    <p class="truncate text-sm font-semibold text-slate-900">{{ $a->title }}</p>
                    <p class="truncate text-xs text-slate-500">
                        {{ $a->audienceLabel() }} · {{ $a->publish_at->timezone(config('nexora.display_timezone'))->format('d M Y, g:i A') }}
                        @if ($a->author) · {{ $a->author->name }} @endif
                    </p>
                </div>
                @if ($a->isScheduled()) <x-ui.badge color="amber">{{ __('Scheduled') }}</x-ui.badge>
                @elseif ($a->isEnded()) <x-ui.badge>{{ __('Ended') }}</x-ui.badge>
                @else <x-ui.badge color="green">{{ __('Showing') }}</x-ui.badge> @endif
                <span class="w-24 text-right text-xs text-slate-500"><span class="font-semibold tabular-nums text-slate-900">{{ $s['read'] }}</span> / {{ $s['reach'] }} {{ __('read') }}</span>
            </a>
        @empty
            <x-ui.empty-state icon="megaphone" :title="__('No announcements yet')" :description="__('Tell students about a new class, a change of time, or a reminder.')">
                <x-ui.button :href="route('manage.announcements.create')" icon="plus">{{ __('New announcement') }}</x-ui.button>
            </x-ui.empty-state>
        @endforelse
    </x-ui.card>

    @if ($announcements->hasPages())
        <div class="mt-4">{{ $announcements->links() }}</div>
    @endif
</x-layouts.manage>
