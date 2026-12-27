<x-layouts.manage :title="$announcement->title" :subtitle="$announcement->audienceLabel()">
    <x-slot:actions>
        <x-ui.button :href="route('manage.announcements.edit', $announcement)" variant="secondary" size="sm">{{ __('Edit') }}</x-ui.button>
    </x-slot:actions>

    <div class="grid gap-6 lg:grid-cols-[1fr_20rem]">
        <div>
            <p class="mb-2 text-xs font-semibold uppercase tracking-wide text-slate-500">{{ __('What students see') }}</p>
            @include('student.partials.announcement', ['a' => $announcement, 'site' => $site, 'full' => true, 'unread' => false])
        </div>

        <div class="space-y-6">
            <x-ui.card>
                <div class="flex items-end justify-between">
                    <div>
                        <p class="text-xs font-semibold uppercase tracking-wide text-slate-500">{{ __('Read') }}</p>
                        <p class="mt-1 text-3xl font-semibold text-slate-900">{{ $stats['read'] }} <span class="text-base font-normal text-slate-500">/ {{ $stats['reach'] }}</span></p>
                    </div>
                    @if ($stats['reach'])
                        <span class="text-sm font-medium text-slate-600">{{ round($stats['read'] / $stats['reach'] * 100) }}%</span>
                    @endif
                </div>
                @if ($stats['reach'])
                    <div class="mt-3 h-2 overflow-hidden rounded-full bg-slate-100"><div class="h-full rounded-full bg-accent-600" style="width: {{ round($stats['read'] / $stats['reach'] * 100) }}%"></div></div>
                @endif
                <dl class="mt-5 space-y-3 text-sm">
                    <div class="flex justify-between gap-4"><dt class="text-slate-500">{{ __('To') }}</dt><dd class="text-right font-medium text-slate-900">{{ $announcement->audienceLabel() }}</dd></div>
                    <div class="flex justify-between gap-4"><dt class="text-slate-500">{{ __('From') }}</dt><dd class="text-right font-medium text-slate-900">{{ $announcement->publish_at->timezone(config('nexora.display_timezone'))->format('d M Y, g:i A') }}</dd></div>
                    @if ($announcement->expires_on)
                        <div class="flex justify-between gap-4"><dt class="text-slate-500">{{ __('Until') }}</dt><dd class="font-medium text-slate-900">{{ $announcement->expires_on->format('d M Y') }}</dd></div>
                    @endif
                    @if ($announcement->author)
                        <div class="flex justify-between gap-4"><dt class="text-slate-500">{{ __('By') }}</dt><dd class="font-medium text-slate-900">{{ $announcement->author->name }}</dd></div>
                    @endif
                </dl>
                @if ($announcement->audience === 'students')
                    <div class="mt-4 flex flex-wrap gap-1.5 border-t border-slate-100 pt-4">
                        @foreach ($announcement->students as $s)
                            <x-ui.badge>{{ $s->user?->name }} · {{ $s->student_code }}</x-ui.badge>
                        @endforeach
                    </div>
                @endif
            </x-ui.card>

            <form method="POST" action="{{ route('manage.announcements.destroy', $announcement) }}" x-data x-on:submit="if (! window.confirm(@js(__('Delete this announcement? Students will no longer see it.')))) $event.preventDefault()">
                @csrf @method('DELETE')
                <x-ui.button variant="ghost" size="sm" class="text-red-600">{{ __('Delete') }}</x-ui.button>
            </form>
        </div>
    </div>
</x-layouts.manage>
