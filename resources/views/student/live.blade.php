<x-layouts.student :title="__('Live classes')">
    <h1 class="text-xl font-semibold tracking-tight text-slate-900">{{ __('Live classes') }}</h1>
    <p class="mt-1 text-sm text-slate-500">{{ __('The Join button opens :minutes minutes before each class.', ['minutes' => \App\Models\LiveSession::JOIN_EARLY_MINUTES]) }}</p>

    <x-ui.card class="mt-6" :padding="$sessions->isEmpty()">
        @forelse ($sessions as $item)
            @include('student.partials.live-row', ['item' => $item])
        @empty
            <x-ui.empty-state icon="video" :title="__('No live classes coming up')" :description="__('When your teacher schedules a class, it shows here.')" />
        @endforelse
    </x-ui.card>
</x-layouts.student>
