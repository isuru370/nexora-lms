<x-layouts.manage :title="$site->isInstitute() ? __('Teachers & staff') : __('Assistants')">
    <x-slot:actions>
        @if ($site->isInstitute())
            @if ($site->nexora_url && $site->nexora_key)
                <x-ui.button :href="route('manage.nexora.index')" variant="secondary" size="sm" icon="download">{{ __('Import from Nexora') }}</x-ui.button>
            @endif
            <x-ui.button :href="route('manage.staff.create')" icon="plus" size="sm">{{ __('Add teacher') }}</x-ui.button>
        @endif
        <x-ui.button :href="route('manage.staff.create', ['role' => 'assistant'])" icon="plus" size="sm" :variant="$site->isInstitute() ? 'secondary' : 'primary'">{{ __('Add assistant') }}</x-ui.button>
    </x-slot:actions>

    <div class="space-y-6">
        @foreach (session('invite_links', []) as $inv)
            <x-ui.card :title="__('Login link for :name', ['name' => $inv['name']])"
                :description="__('The email could not be sent. Works once, for 48 hours. Send it on WhatsApp, only to that person.')">
                <div x-data="{ copied: false }" class="flex flex-col gap-3 sm:flex-row">
                    <input type="text" readonly value="{{ $inv['link'] }}" x-ref="link"
                        class="block h-11 w-full rounded-xl border-0 bg-slate-50 px-3.5 font-mono text-xs text-slate-700 ring-1 ring-inset ring-slate-200">
                    <x-ui.button type="button" variant="secondary" icon="link" x-on:click="navigator.clipboard.writeText($refs.link.value); copied = true">
                        <span x-text="copied ? @js(__('Copied')) : @js(__('Copy link'))"></span>
                    </x-ui.button>
                </div>
            </x-ui.card>
        @endforeach

        @if (session('invite_link'))
            <x-ui.card :title="__('Login link for :name', ['name' => session('invite_link.name')])"
                :description="__('Works once, for 48 hours. You can send it on WhatsApp. Only send it to that person.')">
                <div x-data="{ copied: false }" class="flex flex-col gap-3 sm:flex-row">
                    <input type="text" readonly value="{{ session('invite_link.link') }}" x-ref="link"
                        class="block h-11 w-full rounded-xl border-0 bg-slate-50 px-3.5 font-mono text-xs text-slate-700 ring-1 ring-inset ring-slate-200">
                    <x-ui.button type="button" variant="secondary" icon="link"
                        x-on:click="navigator.clipboard.writeText($refs.link.value); copied = true">
                        <span x-text="copied ? @js(__('Copied')) : @js(__('Copy link'))"></span>
                    </x-ui.button>
                </div>
            </x-ui.card>
        @endif

        @if ($site->isInstitute())
            <x-ui.card :title="__('Teachers')" :description="__('Each teacher logs in at this panel and sees only their own classes.')" :padding="false">
                @include('manage.staff.partials.list', [
                    'people' => $teachers,
                    'empty' => __('No teachers yet. Add the teachers who teach online classes here.'),
                ])
            </x-ui.card>
        @endif

        <x-ui.card :title="__('Assistants')" :description="__('Help with the whole site: what they can do is set per person.')" :padding="false">
            @include('manage.staff.partials.list', [
                'people' => $assistants,
                'empty' => __('No assistants yet.'),
            ])
        </x-ui.card>
    </div>
</x-layouts.manage>
