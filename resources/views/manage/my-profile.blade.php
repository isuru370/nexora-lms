<x-layouts.manage :title="__('My profile')" :subtitle="__('Your page on the site')">
    <x-slot:actions>
        @if ($member->profileUrl())
            <x-ui.button :href="$member->profileUrl()" target="_blank" variant="secondary" size="sm" icon="external">{{ __('View my page') }}</x-ui.button>
        @endif
    </x-slot:actions>

    <form method="POST" action="{{ route('manage.my-profile.update') }}" enctype="multipart/form-data" class="mx-auto max-w-3xl space-y-6">
        @csrf
        @method('PUT')

        @unless ($member->show_on_site)
            <div class="flex items-center gap-2 rounded-2xl bg-amber-50 px-4 py-3 text-sm text-amber-800 ring-1 ring-amber-200">
                <x-ui.icon name="alert" class="size-5 shrink-0" /> {{ __('Your page is hidden for now. The institute admin can show it.') }}
            </div>
        @endunless

        <x-ui.card :title="__('Card')" :description="__('Shown in Our teachers and next to your classes.')">
            <div class="space-y-6">
                <x-ui.image-upload name="photo" :label="__('Photo')" shape="circle" :current="$member->photoUrl()" :hint="__('Square photo works best. Up to 2 MB.')" />
                <x-ui.input name="subject_line" :label="__('Subjects')" :value="$member->subject_line" :placeholder="__('e.g. A/L Physics · Sinhala medium')" />
                <x-ui.textarea name="bio" :label="__('Short description')" :value="$member->bio" :max="300" :hint="__('One or two lines, on your card.')" />
            </div>
        </x-ui.card>

        <x-ui.card :title="__('Your page')" :description="__('Students and visitors see this when they open your name: your banner, about you, your classes and your free videos.')">
            @include('manage.staff._profile', ['member' => $member])
            <p class="mt-5 rounded-xl bg-slate-50 px-4 py-3 text-sm text-slate-600 ring-1 ring-slate-200/70">
                {{ __('Free videos: open a lesson and set it to “Free for everyone”. It then shows on your page for anyone to watch.') }}
            </p>
        </x-ui.card>

        <div class="flex justify-end gap-3">
            <x-ui.button icon="check">{{ __('Save') }}</x-ui.button>
        </div>
    </form>
</x-layouts.manage>
