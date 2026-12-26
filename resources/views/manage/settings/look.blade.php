<x-layouts.manage :title="__('Settings')">
    @include('manage.settings._tabs', ['active' => 'look'])

    <form method="POST" action="{{ route('manage.settings.update') }}" enctype="multipart/form-data" class="mx-auto max-w-3xl space-y-6">
        @csrf
        @method('PUT')
        <input type="hidden" name="section" value="look">

        <x-ui.card :title="__('Students\' dashboard banner')" :description="__('A wide picture at the top of every student\'s home page: a new class, a seminar, exam news.')">
            <div class="space-y-5">
                <x-ui.image-upload name="banner" :label="__('Banner')" shape="banner" :current="$teacher->bannerUrl()"
                    :hint="__('1600 × 500 is best (it is cut to that shape). JPG or PNG, up to 4 MB.')" />
                <x-ui.input name="banner_link" type="url" :label="__('Link (optional)')" :value="$teacher->banner_link"
                    :placeholder="'https://'" :hint="__('Where the banner goes when tapped, e.g. a class page on your site.')" />
            </div>
        </x-ui.card>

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
