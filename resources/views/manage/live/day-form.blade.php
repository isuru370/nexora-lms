@php $editing = $session->exists; @endphp

<x-layouts.manage :title="$editing ? __('Edit class day') : __('Add one class day')" :subtitle="$offering->title">
    <form method="POST" action="{{ $editing ? route('manage.live.day.update', $session) : route('manage.live.day.store', $offering) }}" class="mx-auto max-w-3xl space-y-6">
        @csrf
        @if ($editing) @method('PUT') @endif

        @if ($editing && $session->live_series_id)
            <div class="flex gap-3 rounded-2xl bg-blue-50 p-4 text-sm text-blue-900 ring-1 ring-blue-200">
                <x-ui.icon name="sparkles" class="size-5 shrink-0" />
                <p>{{ __('This changes only this day. Later schedule changes will leave it as you set it here.') }}</p>
            </div>
        @endif

        <x-ui.card :title="__('When')">
            <div class="space-y-5">
                <div class="grid gap-5 sm:grid-cols-3">
                    <x-ui.input name="date" type="date" :label="__('Date')" :value="$editing ? $session->local()->toDateString() : null" required />
                    <x-ui.input name="start_time" type="time" :label="__('Starts at')" :value="$editing ? $session->local()->format('H:i') : '08:00'" required />
                    <x-ui.input name="end_time" type="time" :label="__('Ends at')" :value="$editing ? $session->local('ends_at')->format('H:i') : '12:00'" required />
                </div>
                <x-ui.input name="title" :label="__('Title (optional)')" :value="$session->title" :placeholder="__('e.g. Revision – Organic chemistry')" />
            </div>
        </x-ui.card>

        @include('manage.live._zoom', ['model' => $session])

        <div class="flex justify-end gap-3">
            <x-ui.button :href="$editing ? route('manage.live.show', $session) : route('manage.classes.show', $offering)" variant="secondary">{{ __('Cancel') }}</x-ui.button>
            <x-ui.button icon="check">{{ __('Save') }}</x-ui.button>
        </div>
    </form>
</x-layouts.manage>
