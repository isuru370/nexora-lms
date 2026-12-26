<x-layouts.manage :title="__('Live classes')" :subtitle="now(config('nexora.display_timezone'))->format('l, j F Y')">
    @error('live')
        <div class="mb-6 flex items-center gap-2 rounded-2xl bg-red-50 px-4 py-3 text-sm text-red-700 ring-1 ring-red-200">
            <x-ui.icon name="alert" class="size-5 shrink-0" /> {{ $message }}
        </div>
    @enderror

    <div class="space-y-6">
        <x-ui.card :title="__('Today')" :description="__('Press Start to open Zoom as the host.')" :padding="false">
            @forelse ($todays as $session)
                @include('manage.live._row', ['session' => $session, 'showClass' => true])
            @empty
                <x-ui.empty-state icon="calendar" :title="__('No classes today')"
                    :description="$upcoming->isEmpty() ? __('Make a live class in Classes & lessons, with its schedule.') : null" />
            @endforelse
        </x-ui.card>

        <div class="grid gap-6 lg:grid-cols-2">
            <x-ui.card :title="__('Coming up')" :padding="false">
                @forelse ($upcoming as $session)
                    @include('manage.live._row', ['session' => $session, 'showClass' => true])
                @empty
                    <p class="px-5 py-6 text-center text-sm text-slate-500 sm:px-6">{{ __('Nothing after today.') }}</p>
                @endforelse
            </x-ui.card>

            <x-ui.card :title="__('Recordings to add')" :description="__('Finished classes with no video yet.')" :padding="false">
                @forelse ($needRecording as $session)
                    @include('manage.live._row', ['session' => $session, 'showClass' => true])
                @empty
                    <x-ui.empty-state icon="check-circle" :title="__('All caught up')" />
                @endforelse
            </x-ui.card>
        </div>
    </div>
</x-layouts.manage>
