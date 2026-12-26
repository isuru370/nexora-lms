@php
    $editing = $series->exists;
    $days = [1 => __('Monday'), 2 => __('Tuesday'), 3 => __('Wednesday'), 4 => __('Thursday'), 5 => __('Friday'), 6 => __('Saturday'), 7 => __('Sunday')];
    $chosen = array_map('intval', old('weekdays', $series->weekdays ?? []));
@endphp

<x-layouts.manage :title="$editing ? __('Edit schedule') : __('New schedule')" :subtitle="$offering->title">
    <form method="POST" action="{{ $editing ? route('manage.live.series.update', $series) : route('manage.live.series.store', $offering) }}" class="mx-auto max-w-3xl space-y-6">
        @csrf
        @if ($editing) @method('PUT') @endif

        @if ($editing)
            <div class="flex gap-3 rounded-2xl bg-blue-50 p-4 text-sm text-blue-900 ring-1 ring-blue-200">
                <x-ui.icon name="sparkles" class="size-5 shrink-0" />
                <p>{{ __('Changes apply to days from now on. Days that are already over (their attendance and recordings) stay as they are.') }}</p>
            </div>
        @endif

        <x-ui.card :title="__('When')">
            <div class="space-y-5">
                <div class="grid gap-5 sm:grid-cols-2">
                    <x-ui.input name="starts_on" type="date" :label="__('From')" :value="$series->starts_on?->toDateString()" required />
                    <x-ui.input name="ends_on" type="date" :label="__('To')" :value="$series->ends_on?->toDateString()" required />
                </div>
                <div class="grid gap-5 sm:grid-cols-2">
                    <x-ui.input name="start_time" type="time" :label="__('Starts at')" :value="substr((string) $series->start_time, 0, 5)" required />
                    <x-ui.input name="end_time" type="time" :label="__('Ends at')" :value="substr((string) $series->end_time, 0, 5)" required />
                </div>
                <fieldset>
                    <legend class="text-sm font-medium text-slate-700">{{ __('Days') }}</legend>
                    <div class="mt-2 flex flex-wrap gap-2">
                        @foreach ($days as $n => $name)
                            <label class="cursor-pointer select-none">
                                <input type="checkbox" name="weekdays[]" value="{{ $n }}" class="peer sr-only" @checked(in_array($n, $chosen, true))>
                                <span class="block rounded-xl px-3.5 py-2 text-sm font-medium text-slate-700 ring-1 ring-slate-200 transition peer-checked:bg-accent-600 peer-checked:text-white peer-checked:ring-accent-600 peer-focus-visible:ring-2 peer-focus-visible:ring-accent-500">{{ $name }}</span>
                            </label>
                        @endforeach
                    </div>
                    @error('weekdays') <p class="mt-1.5 text-sm text-red-600">{{ $message }}</p> @enderror
                </fieldset>
                <x-ui.input name="title" :label="__('Title (optional)')" :value="$series->title" :placeholder="__('e.g. Theory class')" />
            </div>
        </x-ui.card>

        @include('manage.live._zoom', ['model' => $series])

        @if ($editing && ($editedAlone ?? 0) > 0)
            <x-ui.card>
                <x-ui.toggle name="include_edited" :label="__('Also change the :count days I changed one by one', ['count' => $editedAlone])"
                    :hint="__('Off: those days keep their own time and link.')" />
            </x-ui.card>
        @endif

        <div class="flex flex-wrap items-center justify-between gap-3">
            <div>
                @if ($editing)
                    <x-ui.button type="submit" form="end-series" variant="ghost">{{ __('Remove days still to come') }}</x-ui.button>
                @endif
            </div>
            <div class="flex gap-3">
                <x-ui.button :href="route('manage.classes.show', $offering)" variant="secondary">{{ __('Cancel') }}</x-ui.button>
                <x-ui.button icon="check">{{ $editing ? __('Save schedule') : __('Make class days') }}</x-ui.button>
            </div>
        </div>
    </form>

    @if ($editing)
        <form id="end-series" method="POST" action="{{ route('manage.live.series.end', $series) }}" class="hidden"
            onsubmit="return confirm(@js(__('Remove all days of this schedule that have not started yet?')))">
            @csrf @method('DELETE')
        </form>
    @endif
</x-layouts.manage>
