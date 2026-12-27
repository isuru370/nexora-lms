{{-- Class extras: seminar, tute pack, paper. Each is paid once per student. --}}
@php $items = $offering->items; @endphp
<x-ui.card id="extras" class="mt-8" :title="__('Extra payments')" :description="__('A seminar, a tute pack, a paper… each student pays each one once. Online: students can pay it with a slip; off: at the office only.')" :padding="false">
    @error('item') <p class="mx-5 mt-4 rounded-xl bg-red-50 px-4 py-2.5 text-sm text-red-700 ring-1 ring-red-200 sm:mx-6">{{ $message }}</p> @enderror

    @foreach ($items as $item)
        <div x-data="{ edit: false }" class="border-b border-slate-100 px-5 py-3.5 last:border-0 sm:px-6">
            <div x-show="! edit" class="flex flex-wrap items-center gap-3">
                <div class="min-w-0 flex-1">
                    <p @class(['truncate text-sm font-medium', 'text-slate-900' => $item->is_active, 'text-slate-400 line-through' => ! $item->is_active])>{{ $item->name }}</p>
                    <p class="text-xs text-slate-500">
                        {{ $item->online ? __('Online and office') : __('Office only') }}
                        @if ($item->show_until) · {{ __('until :date', ['date' => $item->show_until->format('d M Y')]) }} @endif
                        @unless ($item->is_active) · {{ __('Off') }} @endunless
                    </p>
                </div>
                <span class="text-sm font-semibold tabular-nums text-slate-900">{{ $item->amountLabel() }}</span>
                <button type="button" x-on:click="edit = true" class="text-xs font-medium text-accent-700 hover:underline">{{ __('Edit') }}</button>
            </div>
            <form x-show="edit" x-cloak method="POST" action="{{ route('manage.classes.items.update', [$offering, $item]) }}" class="grid gap-3 sm:grid-cols-[1fr_9rem_10rem]">
                @csrf @method('PUT')
                <x-ui.input name="name" :label="__('Name')" :value="$item->name" maxlength="80" required />
                <x-ui.input name="amount" type="number" min="1" step="1" :label="__('Amount (LKR)')" :value="(int) $item->amount" required />
                <x-ui.input name="show_until" type="date" :label="__('Online until')" :value="$item->show_until?->toDateString()" />
                <div class="flex flex-wrap items-center gap-5 sm:col-span-3">
                    <x-ui.toggle name="online" :checked="$item->online" :label="__('Students can pay online')" />
                    <x-ui.toggle name="is_active" :checked="$item->is_active" :label="__('On')" />
                </div>
                <div class="flex flex-wrap gap-2 sm:col-span-3">
                    <x-ui.button size="sm" icon="check">{{ __('Save') }}</x-ui.button>
                    <x-ui.button type="button" size="sm" variant="ghost" x-on:click="edit = false">{{ __('Cancel') }}</x-ui.button>
                    <x-ui.button type="submit" form="del-item-{{ $item->id }}" size="sm" variant="ghost" class="ml-auto text-red-600">{{ __('Delete') }}</x-ui.button>
                </div>
            </form>
            <form id="del-item-{{ $item->id }}" method="POST" action="{{ route('manage.classes.items.destroy', [$offering, $item]) }}" class="hidden">@csrf @method('DELETE')</form>
        </div>
    @endforeach

    <form method="POST" action="{{ route('manage.classes.items.store', $offering) }}" x-data="{ open: {{ $items->isEmpty() ? 'true' : 'false' }} }"
          class="rounded-b-2xl bg-slate-50 px-5 py-4 sm:px-6">
        @csrf
        <x-ui.button type="button" size="sm" variant="secondary" icon="plus" x-show="! open" x-on:click="open = true">{{ __('Add an extra payment') }}</x-ui.button>
        <div x-show="open" x-cloak class="grid gap-3 sm:grid-cols-[1fr_9rem_10rem]">
            <x-ui.input name="name" :label="__('Name')" maxlength="80" required :placeholder="__('e.g. January seminar, Tute pack 1')" />
            <x-ui.input name="amount" type="number" min="1" step="1" :label="__('Amount (LKR)')" required />
            <x-ui.input name="show_until" type="date" :label="__('Online until')" :hint="__('Optional')" />
            <div class="sm:col-span-3"><x-ui.toggle name="online" :checked="true" :label="__('Students can pay online')" :hint="__('Off: you take it at the office only.')" /></div>
            <div class="sm:col-span-3"><x-ui.button size="sm" icon="check">{{ __('Add') }}</x-ui.button></div>
        </div>
    </form>
</x-ui.card>
