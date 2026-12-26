<x-layouts.manage :title="__('Settings')">
    @include('manage.settings._tabs', ['active' => 'profile'])

    <form method="POST" action="{{ route('manage.settings.update') }}" enctype="multipart/form-data" class="mx-auto max-w-3xl space-y-6">
        @csrf
        @method('PUT')
        <input type="hidden" name="section" value="profile">

        <x-ui.card :title="__('Profile')" :description="__('How students see you on your site.')">
            <div class="space-y-6">
                <div class="grid gap-6 sm:grid-cols-2">
                    <x-ui.image-upload name="photo" :label="__('Your photo')" shape="circle" :current="$teacher->photoUrl()" :hint="__('Square photo works best. Up to 2 MB.')" />
                    <x-ui.image-upload name="logo" :label="__('Logo')" shape="square" :current="$teacher->logoUrl()" :hint="__('Shown in your site header. PNG with transparent background is best.')" />
                </div>

                <div class="grid gap-5 sm:grid-cols-2">
                    <x-ui.input name="display_name" :label="__('Display name')" :value="$teacher->display_name" required />
                    <x-ui.input name="subject_line" :label="__('Subject line')" :value="$teacher->subject_line" :placeholder="__('e.g. A/L Physics · Sinhala medium')" />
                </div>

                <x-ui.textarea name="bio" :label="__('Short description')" :value="$teacher->bio" :max="300"
                    :placeholder="__('e.g. Teaching A/L Physics in Sinhala medium for 10 years. Theory, revision and paper classes.')" />
            </div>
        </x-ui.card>

        <x-ui.card :title="__('Contact')" :description="__('Students tap the WhatsApp button on your site to reach you.')">
            <x-ui.input name="whatsapp" type="tel" :label="__('WhatsApp number')" :value="\App\Support\Phone::display($teacher->whatsapp)" placeholder="077 123 4567" inputmode="tel" class="max-w-sm" />
        </x-ui.card>


        <div class="sticky bottom-0 -mx-4 flex justify-end gap-3 border-t border-slate-200/70 bg-slate-50/90 px-4 py-4 backdrop-blur sm:mx-0 sm:rounded-2xl sm:border sm:px-5">
            <x-ui.button :href="route('tenant.home')" target="_blank" variant="secondary" icon="external">{{ __('View my site') }}</x-ui.button>
            <x-ui.button icon="check">{{ __('Save changes') }}</x-ui.button>
        </div>
    </form>
</x-layouts.manage>
