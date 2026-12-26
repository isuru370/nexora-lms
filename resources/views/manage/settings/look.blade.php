<x-layouts.manage :title="__('Settings')">
    @include('manage.settings._tabs', ['active' => 'look'])

    @php $banners = \App\Models\Banner::query()->ordered()->with('offering')->get(); @endphp
    <div class="mx-auto mb-6 max-w-3xl">
        @error('banner')
            <div class="mb-4 flex items-center gap-2 rounded-2xl bg-red-50 px-4 py-3 text-sm text-red-700 ring-1 ring-red-200"><x-ui.icon name="alert" class="size-5 shrink-0" /> {{ $message }}</div>
        @enderror
        <x-ui.card :title="__('Students\' home page banners')" :padding="false"
            :description="__('Up to :max pictures that slide by themselves at the top of every student\'s home page: a new class, a seminar, exam news. Each can open a class, a page or a link.', ['max' => \App\Models\Banner::MAX])">
            @forelse ($banners as $banner)
                <div class="flex flex-wrap items-center gap-4 border-b border-slate-100 px-5 py-4 last:border-0 sm:flex-nowrap sm:px-6">
                    <img src="{{ $banner->imageUrl() }}" alt="" class="aspect-[16/5] w-40 shrink-0 rounded-lg object-cover ring-1 ring-slate-200 {{ $banner->isShowingToday() ? '' : 'opacity-50' }}">
                    <div class="min-w-0 flex-1">
                        <p class="truncate text-sm font-medium text-slate-900">{{ $banner->linkLabel() }}</p>
                        <div class="mt-1 flex flex-wrap items-center gap-1.5 text-xs text-slate-500">
                            @if (! $banner->is_active)
                                <x-ui.badge>{{ __('Off') }}</x-ui.badge>
                            @elseif ($banner->isShowingToday())
                                <x-ui.badge color="green">{{ __('Showing') }}</x-ui.badge>
                            @else
                                <x-ui.badge color="amber">{{ __('Not today') }}</x-ui.badge>
                            @endif
                            @if ($banner->button_text) <x-ui.badge color="ink">{{ $banner->button_text }}</x-ui.badge> @endif
                            @if ($banner->starts_on || $banner->ends_on)
                                <span>{{ $banner->starts_on?->format('d M') ?? '…' }} → {{ $banner->ends_on?->format('d M Y') ?? '…' }}</span>
                            @endif
                        </div>
                    </div>
                    <div class="flex shrink-0 items-center gap-1 max-sm:w-full max-sm:justify-end">
                        @foreach (['up' => '↑', 'down' => '↓'] as $dir => $arrow)
                            <form method="POST" action="{{ route('manage.banners.move', $banner) }}">
                                @csrf @method('PUT')
                                <input type="hidden" name="direction" value="{{ $dir }}">
                                <button class="grid size-9 place-items-center rounded-lg text-slate-500 hover:bg-slate-100 disabled:opacity-30" @disabled(($dir === 'up' && $loop->parent->first) || ($dir === 'down' && $loop->parent->last)) title="{{ $dir === 'up' ? __('Move up') : __('Move down') }}">{{ $arrow }}</button>
                            </form>
                        @endforeach
                        <form method="POST" action="{{ route('manage.banners.toggle', $banner) }}">
                            @csrf @method('PUT')
                            <x-ui.button variant="ghost" size="sm">{{ $banner->is_active ? __('Turn off') : __('Turn on') }}</x-ui.button>
                        </form>
                        <x-ui.button :href="route('manage.banners.edit', $banner)" variant="secondary" size="sm">{{ __('Edit') }}</x-ui.button>
                        <form method="POST" action="{{ route('manage.banners.destroy', $banner) }}" onsubmit="return confirm(@js(__('Delete this banner?')))">
                            @csrf @method('DELETE')
                            <button class="grid size-9 place-items-center rounded-lg text-slate-400 hover:bg-red-50 hover:text-red-600" title="{{ __('Delete') }}"><x-ui.icon name="x" class="size-4" /></button>
                        </form>
                    </div>
                </div>
            @empty
                <x-ui.empty-state icon="sparkles" :title="__('No banners yet')" :description="__('Add a picture for a new class, a seminar or exam news.')" />
            @endforelse
            @if ($banners->count() < \App\Models\Banner::MAX)
                <div class="border-t border-slate-100 px-5 py-4 sm:px-6">
                    <x-ui.button :href="route('manage.banners.create')" icon="plus" size="sm">{{ __('Add a banner') }}</x-ui.button>
                    <span class="ml-2 text-xs text-slate-500">{{ __(':count of :max', ['count' => $banners->count(), 'max' => \App\Models\Banner::MAX]) }}</span>
                </div>
            @endif
        </x-ui.card>
    </div>

    <form method="POST" action="{{ route('manage.settings.update') }}" enctype="multipart/form-data" class="mx-auto max-w-3xl space-y-6">
        @csrf
        @method('PUT')
        <input type="hidden" name="section" value="look">


        @php
            $presets = collect(\App\Support\Theme::PRESETS)->map(fn ($p) => ['name' => __($p[0]), 'main' => $p[1], 'sidebar' => $p[2]])->values();
            $current = \App\Support\Theme::for($teacher);
        @endphp

        <x-ui.card :title="__('Theme colours')" :description="__('The colours of your site and panel. Main colour: buttons, links and highlights. Menu colour: the side menu, the login page and the top of your site.')">
            <div x-data="{ main: @js(old('brand_color', $current->main)), sidebar: @js(old('sidebar_color', $current->sidebar)) }" class="space-y-6">
                <input type="hidden" name="brand_color" x-bind:value="main">
                <input type="hidden" name="sidebar_color" x-bind:value="sidebar">

                <div>
                    <p class="text-sm font-medium text-slate-700">{{ __('Ready-made themes') }}</p>
                    <div class="mt-2 grid grid-cols-4 gap-2 sm:grid-cols-8">
                        @foreach ($presets as $preset)
                            <button type="button" class="group rounded-xl p-1.5 text-center ring-1 transition hover:bg-slate-50"
                                x-bind:class="main === '{{ $preset['main'] }}' && sidebar === '{{ $preset['sidebar'] }}' ? 'ring-2 ring-slate-900' : 'ring-slate-200'"
                                x-on:click="main = '{{ $preset['main'] }}'; sidebar = '{{ $preset['sidebar'] }}'">
                                <span class="flex h-9 overflow-hidden rounded-lg ring-1 ring-black/5">
                                    <span class="w-1/2" style="background-color: {{ $preset['sidebar'] }}"></span>
                                    <span class="w-1/2" style="background-color: {{ $preset['main'] }}"></span>
                                </span>
                                <span class="mt-1 block truncate text-[11px] font-medium text-slate-600">{{ $preset['name'] }}</span>
                            </button>
                        @endforeach
                    </div>
                </div>

                <div class="grid gap-5 sm:grid-cols-2">
                    @foreach (['main' => __('Main colour'), 'sidebar' => __('Menu colour')] as $key => $label)
                        <div>
                            <p class="text-sm font-medium text-slate-700">{{ $label }}</p>
                            <label class="mt-1.5 flex h-11 cursor-pointer items-center gap-3 rounded-xl px-3 ring-1 ring-slate-200 focus-within:ring-ink-500">
                                <span class="size-7 shrink-0 rounded-lg ring-1 ring-black/10" x-bind:style="'background-color:' + {{ $key }}"></span>
                                <span class="font-mono text-sm text-slate-700" x-text="{{ $key }}"></span>
                                <span class="ml-auto text-xs font-medium text-accent-700">{{ __('Change') }}</span>
                                <input type="color" class="sr-only" x-model="{{ $key }}">
                            </label>
                            @error($key === 'main' ? 'brand_color' : 'sidebar_color') <p class="mt-1.5 text-sm text-red-600">{{ $message }}</p> @enderror
                        </div>
                    @endforeach
                </div>

                {{-- Preview: a small panel and a student's button --}}
                <div>
                    <p class="text-sm font-medium text-slate-700">{{ __('Preview') }}</p>
                    <div class="mt-2 flex overflow-hidden rounded-2xl ring-1 ring-slate-200">
                        <div class="w-36 shrink-0 space-y-1.5 p-3 sm:w-44" x-bind:style="'background-color:' + sidebar">
                            <p class="truncate px-2 pb-1 text-sm font-semibold text-white">{{ $teacher->display_name }}</p>
                            <span class="block rounded-lg bg-white/15 px-2 py-1.5 text-xs font-medium text-white">{{ __('Dashboard') }}</span>
                            <span class="block px-2 py-1.5 text-xs text-white/70">{{ __('Classes & lessons') }}</span>
                            <span class="block px-2 py-1.5 text-xs text-white/70">{{ __('Students') }}</span>
                        </div>
                        <div class="flex flex-1 flex-col justify-center gap-3 bg-slate-50 p-4">
                            <span class="text-sm font-semibold text-slate-900">{{ __('2027 A/L Chemistry') }}</span>
                            <span class="text-xs font-medium" x-bind:style="'color:' + main">{{ __('View class') }} →</span>
                            <span class="inline-flex h-9 w-max items-center rounded-xl px-4 text-sm font-semibold text-white shadow-sm" x-bind:style="'background-color:' + main">{{ __('Join a class') }}</span>
                        </div>
                    </div>
                    <p class="mt-2 text-xs text-slate-500">{{ __('Text on both colours is white, so pick colours dark enough to read.') }}</p>
                </div>

                <button type="button" class="text-sm font-medium text-slate-500 hover:text-slate-800"
                    x-on:click="main = @js(\App\Support\Theme::DEFAULT_MAIN); sidebar = @js(\App\Support\Theme::DEFAULT_SIDEBAR)">{{ __('Back to the default colours') }}</button>
            </div>
        </x-ui.card>


        <div class="sticky bottom-0 -mx-4 flex justify-end gap-3 border-t border-slate-200/70 bg-slate-50/90 px-4 py-4 backdrop-blur sm:mx-0 sm:rounded-2xl sm:border sm:px-5">
            <x-ui.button :href="route('tenant.home')" target="_blank" variant="secondary" icon="external">{{ __('View my site') }}</x-ui.button>
            <x-ui.button icon="check">{{ __('Save changes') }}</x-ui.button>
        </div>
    </form>
</x-layouts.manage>
