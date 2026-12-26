@php
    $editing = $banner->exists;
    $type = old('link_type', $banner->link_type ?? 'none');
    $pages = \App\Models\Banner::pageLabels();
    $site = app(\App\Tenancy\CurrentTeacher::class)->require();
@endphp
<x-layouts.manage :title="$editing ? __('Edit banner') : __('Add a banner')" :subtitle="__('Students\' home page slider')">
    <form method="POST" action="{{ $editing ? route('manage.banners.update', $banner) : route('manage.banners.store') }}" enctype="multipart/form-data"
          class="mx-auto max-w-3xl space-y-6" x-data="{ type: @js($type) }">
        @csrf
        @if ($editing) @method('PUT') @endif

        <x-ui.card :title="__('Picture')" :description="__('1600 × 500 is best (it is cut to that shape from the middle). JPG or PNG, up to 4 MB.')">
            @if ($editing)
                <img src="{{ $banner->imageUrl() }}" alt="" class="mb-4 aspect-[16/5] w-full rounded-2xl object-cover ring-1 ring-slate-200">
            @endif
            <x-ui.image-upload name="image" :label="$editing ? __('Change the picture') : __('Picture')" shape="banner" />
        </x-ui.card>

        <x-ui.card :title="__('When a student taps it')" :description="__('A quick way to the right place: a class to join, the live classes, or any link.')">
            <div class="grid grid-cols-2 gap-2 sm:grid-cols-4">
                @foreach ([
                    'none' => ['x', __('Nothing')],
                    'class' => ['book', __('A class')],
                    'page' => ['arrow-right', __('A page')],
                    'url' => ['link', __('Any link')],
                ] as $value => [$icon, $label])
                    <label class="flex cursor-pointer items-center gap-2 rounded-xl px-3 py-2.5 text-sm font-medium ring-1 transition"
                           x-bind:class="type === '{{ $value }}' ? 'bg-accent-50 text-accent-800 ring-2 ring-accent-500' : 'text-slate-700 ring-slate-200 hover:bg-slate-50'">
                        <input type="radio" name="link_type" value="{{ $value }}" x-model="type" class="sr-only">
                        <x-ui.icon :name="$icon" class="size-4" /> {{ $label }}
                    </label>
                @endforeach
            </div>

            <div class="mt-5 space-y-5">
                <div x-show="type === 'class'" x-cloak>
                    <x-ui.select name="offering_id" :label="__('Class')" :value="$banner->offering_id" :placeholder="__('Pick a class')"
                        :options="$classes->mapWithKeys(fn ($c) => [$c->id => $c->title.($c->is_published ? '' : ' ('.__('draft').')')])->all()"
                        :hint="__('Opens the class page, where students see the fee and join.')" />
                </div>

                <div x-show="type === 'page'" x-cloak>
                    <x-ui.select name="page" :label="__('Page')" :value="$banner->page" :placeholder="__('Pick a page')" :options="$pages"
                        :hint="$site->whatsapp ? null : __('WhatsApp us needs your WhatsApp number (Settings → Profile).')" />
                </div>

                <div x-show="type === 'url'" x-cloak>
                    <x-ui.input name="url" type="url" :label="__('Link')" :value="$banner->url" placeholder="https://" :hint="__('E.g. a Google Form, a YouTube video, a Facebook post. Opens in a new tab.')" />
                </div>

                <div x-show="type !== 'none'" x-cloak>
                    <x-ui.input name="button_text" :label="__('Button on the banner (optional)')" :value="$banner->button_text" maxlength="30"
                        :placeholder="__('e.g. Join now, Register, Watch')" :hint="__('Shown as a button on the picture. Empty: the whole banner is the link.')" />
                </div>
            </div>
        </x-ui.card>

        <x-ui.card :title="__('When to show it')">
            <div class="space-y-5">
                <div class="grid gap-5 sm:grid-cols-2">
                    <x-ui.input name="starts_on" type="date" :label="__('From')" :value="$banner->starts_on?->toDateString()" :hint="__('Optional')" />
                    <x-ui.input name="ends_on" type="date" :label="__('To')" :value="$banner->ends_on?->toDateString()" :hint="__('Optional. After this day it hides by itself.')" />
                </div>
                <x-ui.toggle name="is_active" :checked="old('is_active', $banner->is_active ?? true)" :label="__('On')" :hint="__('Turn off to hide it without deleting it.')" />
            </div>
        </x-ui.card>

        <div class="flex justify-end gap-3">
            <x-ui.button :href="route('manage.settings.look')" variant="secondary">{{ __('Cancel') }}</x-ui.button>
            <x-ui.button icon="check">{{ $editing ? __('Save') : __('Add banner') }}</x-ui.button>
        </div>
    </form>
</x-layouts.manage>
