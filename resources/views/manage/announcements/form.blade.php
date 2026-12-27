@php
    $editing = $announcement->exists;
    $audience = old('audience', $announcement->audience);
    $type = old('link_type', $announcement->link_type ?? 'none');
    $checked = array_map('intval', old('classes', $classIds));
@endphp
<x-layouts.manage :title="$editing ? __('Edit announcement') : __('New announcement')" :subtitle="__('Students see it under the bell and on their home page.')">
    <form method="POST" action="{{ $editing ? route('manage.announcements.update', $announcement) : route('manage.announcements.store') }}" enctype="multipart/form-data"
          class="mx-auto max-w-3xl space-y-6"
          x-data="{
              audience: @js($audience), type: @js($type),
              picked: @js($picked), q: '', found: [], searching: false,
              async search() {
                  if (this.q.trim().length < 2) { this.found = []; return; }
                  this.searching = true;
                  const res = await fetch(@js(route('manage.announcements.students')) + '?q=' + encodeURIComponent(this.q.trim()), { headers: { Accept: 'application/json' } });
                  this.found = res.ok ? await res.json() : [];
                  this.searching = false;
              },
              add(s) { if (! this.picked.some(p => p.id === s.id)) this.picked.push(s); this.q = ''; this.found = []; },
              remove(id) { this.picked = this.picked.filter(p => p.id !== id); },
          }">
        @csrf
        @if ($editing) @method('PUT') @endif

        {{-- 1. Who --}}
        <x-ui.card :title="__('Who gets it?')">
            <div @class(['grid gap-2', 'sm:grid-cols-3' => $canAll, 'sm:grid-cols-2' => ! $canAll])>
                @foreach (array_filter([
                    'all' => $canAll ? ['users', __('Every student'), __('Everyone on the site')] : null,
                    'classes' => ['book', __('Classes'), $canAll ? __('Students of some classes') : __('Students of your classes')],
                    'students' => ['graduation', __('Chosen students'), __('One student or a few')],
                ]) as $value => [$icon, $label, $hint])
                    <label class="flex cursor-pointer items-start gap-3 rounded-xl px-3.5 py-3 ring-1 transition"
                           x-bind:class="audience === '{{ $value }}' ? 'bg-accent-50 ring-2 ring-accent-500' : 'ring-slate-200 hover:bg-slate-50'">
                        <input type="radio" name="audience" value="{{ $value }}" x-model="audience" class="sr-only">
                        <x-ui.icon :name="$icon" class="mt-0.5 size-5 shrink-0 text-accent-700" />
                        <span><span class="block text-sm font-semibold text-slate-900">{{ $label }}</span><span class="block text-xs text-slate-500">{{ $hint }}</span></span>
                    </label>
                @endforeach
            </div>
            @error('audience') <p class="mt-2 text-sm text-red-600">{{ $message }}</p> @enderror

            <div x-show="audience === 'classes'" x-cloak class="mt-5">
                <p class="mb-2 text-sm font-medium text-slate-700">{{ __('Classes') }}</p>
                <div class="grid gap-2 sm:grid-cols-2">
                    @forelse ($classes as $c)
                        <label class="flex cursor-pointer items-center gap-3 rounded-xl px-3.5 py-2.5 text-sm ring-1 ring-slate-200 hover:bg-slate-50 has-[:checked]:bg-accent-50 has-[:checked]:ring-accent-400">
                            <input type="checkbox" name="classes[]" value="{{ $c->id }}" @checked(in_array($c->id, $checked, true)) class="size-4 rounded border-slate-300 text-accent-600 focus:ring-accent-500">
                            <span class="min-w-0 truncate text-slate-800">{{ $c->title }}</span>
                            @unless ($c->is_published) <x-ui.badge class="ml-auto">{{ __('draft') }}</x-ui.badge> @endunless
                        </label>
                    @empty
                        <p class="text-sm text-slate-500">{{ __('No classes yet.') }}</p>
                    @endforelse
                </div>
                @error('classes') <p class="mt-2 text-sm text-red-600">{{ $message }}</p> @enderror
                @error('classes.*') <p class="mt-2 text-sm text-red-600">{{ $message }}</p> @enderror
                <p class="mt-2 text-xs text-slate-500">{{ __('Students who are in the class now see it; a student who joins later sees it too.') }}</p>
            </div>

            <div x-show="audience === 'students'" x-cloak class="mt-5">
                <label class="text-sm font-medium text-slate-700" for="student-search">{{ __('Find a student') }}</label>
                <div class="relative mt-1.5">
                    <x-ui.icon name="search" class="pointer-events-none absolute top-3 left-3.5 size-5 text-slate-400" />
                    <input id="student-search" type="search" x-model="q" x-on:input.debounce.300ms="search()" x-on:keydown.enter.prevent="found[0] && add(found[0])" autocomplete="off"
                           placeholder="{{ __('Name or student number') }}" class="h-11 w-full rounded-xl border-0 pr-3.5 pl-11 text-[15px] ring-1 ring-slate-200 focus:ring-2 focus:ring-ink-500">
                    <div x-show="found.length" x-cloak class="absolute z-10 mt-1 max-h-64 w-full overflow-auto rounded-xl bg-white p-1 shadow-float ring-1 ring-slate-200">
                        <template x-for="s in found" :key="s.id">
                            <button type="button" x-on:click="add(s)" class="flex w-full items-center justify-between gap-3 rounded-lg px-3 py-2 text-left text-sm hover:bg-slate-50">
                                <span class="truncate text-slate-900" x-text="s.name"></span><span class="shrink-0 text-xs text-slate-500" x-text="s.code"></span>
                            </button>
                        </template>
                    </div>
                    <p x-show="q.trim().length >= 2 && ! searching && ! found.length" x-cloak class="mt-1.5 text-xs text-slate-500">{{ __('No student found.') }}</p>
                </div>
                <div class="mt-3 flex flex-wrap gap-2">
                    <template x-for="s in picked" :key="s.id">
                        <span class="inline-flex items-center gap-1.5 rounded-full bg-accent-50 py-1 pr-1.5 pl-3 text-sm text-accent-900 ring-1 ring-accent-200">
                            <span x-text="s.name + ' · ' + s.code"></span>
                            <button type="button" x-on:click="remove(s.id)" class="rounded-full p-0.5 hover:bg-accent-100" aria-label="{{ __('Remove') }}"><x-ui.icon name="x" class="size-3.5" /></button>
                            <input type="hidden" name="students[]" x-bind:value="s.id">
                        </span>
                    </template>
                </div>
                <p class="mt-2 text-xs text-slate-500" x-text="picked.length ? @js(__('Only these students see it.')) : @js(__('Search and tap a name to add.'))"></p>
                @error('students') <p class="mt-2 text-sm text-red-600">{{ $message }}</p> @enderror
            </div>
        </x-ui.card>

        {{-- 2. What --}}
        <x-ui.card :title="__('Message')">
            <div class="space-y-5">
                <x-ui.input name="title" :label="__('Title')" :value="$announcement->title" maxlength="120" required :placeholder="__('e.g. No class this Friday')" />
                <x-ui.textarea name="body" :label="__('Message (optional)')" :value="$announcement->body" :max="5000" rows="6"
                    :placeholder="__('Write it as you would on WhatsApp. Links work.')" />
                <x-ui.image-upload name="image" :label="__('Picture (optional)')" shape="wide" :current="$announcement->imageUrl()" />
            </div>
        </x-ui.card>

        {{-- 3. Button --}}
        <x-ui.card :title="__('Button (optional)')" :description="__('Take students straight to the right place.')">
            <div class="grid grid-cols-2 gap-2 sm:grid-cols-4">
                @foreach (['none' => ['x', __('No button')], 'class' => ['book', __('A class')], 'page' => ['arrow-right', __('A page')], 'url' => ['link', __('Any link')]] as $value => [$icon, $label])
                    <label class="flex cursor-pointer items-center gap-2 rounded-xl px-3 py-2.5 text-sm font-medium ring-1 transition"
                           x-bind:class="type === '{{ $value }}' ? 'bg-accent-50 text-accent-800 ring-2 ring-accent-500' : 'text-slate-700 ring-slate-200 hover:bg-slate-50'">
                        <input type="radio" name="link_type" value="{{ $value }}" x-model="type" class="sr-only">
                        <x-ui.icon :name="$icon" class="size-4" /> {{ $label }}
                    </label>
                @endforeach
            </div>
            <div class="mt-5 space-y-5">
                <div x-show="type === 'class'" x-cloak>
                    <x-ui.select name="offering_id" :label="__('Class')" :value="$announcement->offering_id" :placeholder="__('Pick a class')"
                        :options="$classes->mapWithKeys(fn ($c) => [$c->id => $c->title])->all()" />
                </div>
                <div x-show="type === 'page'" x-cloak>
                    <x-ui.select name="page" :label="__('Page')" :value="$announcement->page" :placeholder="__('Pick a page')" :options="$pages" />
                </div>
                <div x-show="type === 'url'" x-cloak>
                    <x-ui.input name="url" type="url" :label="__('Link')" :value="$announcement->url" placeholder="https://" />
                </div>
                <div x-show="type !== 'none'" x-cloak>
                    <x-ui.input name="button_text" :label="__('Button text')" :value="$announcement->button_text" maxlength="30" :placeholder="__('e.g. Join now, Register, Watch')" />
                </div>
            </div>
        </x-ui.card>

        {{-- 4. When --}}
        <x-ui.card :title="__('When')">
            <div class="space-y-5">
                <div class="grid gap-5 sm:grid-cols-2">
                    <x-ui.input name="publish_at" type="datetime-local" :label="__('Show from')" :value="$publishAt" :hint="__('Empty: now.')" />
                    <x-ui.input name="expires_on" type="date" :label="__('Show until')" :value="$announcement->expires_on?->toDateString()" :hint="__('Optional. After this day it hides by itself.')" />
                </div>
                <x-ui.toggle name="is_pinned" :checked="old('is_pinned', $announcement->is_pinned ?? false)" :label="__('Pin to the top')" :hint="__('Stays first on students\' home page.')" />
            </div>
        </x-ui.card>

        <div class="flex justify-end gap-3">
            <x-ui.button :href="$editing ? route('manage.announcements.show', $announcement) : route('manage.announcements.index')" variant="secondary">{{ __('Cancel') }}</x-ui.button>
            <x-ui.button icon="check">{{ $editing ? __('Save') : __('Send') }}</x-ui.button>
        </div>
    </form>
</x-layouts.manage>
