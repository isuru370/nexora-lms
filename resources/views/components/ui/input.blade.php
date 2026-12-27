@props([
    'name',
    'label' => null,
    'type' => 'text',
    'value' => null,
    'hint' => null,
    'prefix' => null,
    'suffix' => null,
])

@php
    // "schedule[starts_on]" → errors and old input under "schedule.starts_on"
    $key = str_replace(['[', ']'], ['.', ''], $name);
    $id = $attributes->get('id', str_replace('.', '_', $key));
    $error = $errors->first($key);
    $isPassword = $type === 'password';
    $inputValue = $isPassword ? null : old($key, $value);
    $ring = $error
        ? 'ring-red-300 focus-within:ring-red-500'
        : 'ring-slate-200 focus-within:ring-ink-500';
@endphp

<div {{ $attributes->only('class')->merge(['class' => 'space-y-1.5']) }}>
    @if ($label)
        <label for="{{ $id }}" class="block text-sm font-medium text-slate-700">
            {{ $label }}
            @if ($attributes->has('required') && $attributes->get('required') !== false)
                <span class="text-accent-600">*</span>
            @endif
        </label>
    @endif

    <div class="flex items-center rounded-xl bg-white shadow-sm ring-1 ring-inset {{ $ring }} transition focus-within:ring-2"
        @if ($isPassword) x-data="{ show: false }" @endif>
        @if ($prefix)
            <span class="pl-3.5 text-sm text-slate-400 select-none">{{ $prefix }}</span>
        @endif

        <input
            id="{{ $id }}"
            name="{{ $name }}"
            type="{{ $type }}"
            @if ($isPassword) x-bind:type="show ? 'text' : 'password'" @endif
            @if ($inputValue !== null) value="{{ $inputValue }}" @endif
            {{ $attributes->except(['class', 'id'])->merge(['class' => 'block h-11 w-full min-w-0 rounded-xl border-0 bg-transparent px-3.5 text-[15px] text-slate-900 placeholder:text-slate-400 focus:outline-none focus:ring-0']) }}
            @if ($error) aria-invalid="true" aria-describedby="{{ $id }}-error" @endif
        >

        @if ($suffix)
            <span class="pr-3.5 text-sm text-slate-400 select-none">{{ $suffix }}</span>
        @endif

        @if ($isPassword)
            {{-- Show / hide the password, so a typing mistake is easy to see. --}}
            <button type="button" x-on:click="show = ! show" tabindex="-1"
                class="mr-1.5 grid size-9 shrink-0 place-items-center rounded-lg text-slate-400 transition hover:bg-slate-100 hover:text-slate-700"
                x-bind:aria-label="show ? @js(__('Hide password')) : @js(__('Show password'))"
                x-bind:title="show ? @js(__('Hide password')) : @js(__('Show password'))">
                <x-ui.icon name="eye" class="size-5" x-show="! show" />
                <x-ui.icon name="eye-off" class="size-5" x-show="show" x-cloak />
            </button>
        @endif
    </div>

    @if ($error)
        <p id="{{ $id }}-error" class="flex items-center gap-1.5 text-sm text-red-600">
            <x-ui.icon name="alert" class="size-4 shrink-0" />
            {{ $error }}
        </p>
    @elseif ($hint)
        <p class="text-sm text-slate-500">{{ $hint }}</p>
    @endif
</div>
