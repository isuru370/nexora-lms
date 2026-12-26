<x-layouts.manage :title="__('Settings')">
    <form method="POST" action="{{ route('manage.settings.update') }}" enctype="multipart/form-data" class="mx-auto max-w-3xl space-y-6">
        @csrf
        @method('PUT')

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

        <x-ui.card :title="__('Students\' dashboard banner')" :description="__('A wide picture at the top of every student\'s home page: a new class, a seminar, exam news.')">
            <div class="space-y-5">
                <x-ui.image-upload name="banner" :label="__('Banner')" shape="banner" :current="$teacher->bannerUrl()"
                    :hint="__('1600 × 500 is best (it is cut to that shape). JPG or PNG, up to 4 MB.')" />
                <x-ui.input name="banner_link" type="url" :label="__('Link (optional)')" :value="$teacher->banner_link"
                    :placeholder="'https://'" :hint="__('Where the banner goes when tapped, e.g. a class page on your site.')" />
            </div>
        </x-ui.card>

        @php
            $presets = ['#dc2626', '#e11d48', '#ea580c', '#d97706', '#059669', '#0891b2', '#2563eb', '#4f46e5', '#7c3aed', '#334155'];
        @endphp

        <x-ui.card :title="__('Brand colour')" :description="__('Used for buttons and highlights on your site.')">
            <div x-data="{ color: @js(old('brand_color', $teacher->brand_color ?? '#dc2626')) }" class="space-y-4">
                <input type="hidden" name="brand_color" x-bind:value="color">

                <div class="flex flex-wrap items-center gap-3">
                    @foreach ($presets as $preset)
                        <button type="button" class="size-9 rounded-full ring-offset-2 transition hover:scale-110"
                            style="background-color: {{ $preset }}"
                            x-bind:class="color === '{{ $preset }}' ? 'ring-2 ring-slate-900' : 'ring-1 ring-black/10'"
                            x-on:click="color = '{{ $preset }}'"
                            aria-label="{{ $preset }}"></button>
                    @endforeach

                    <label class="relative grid size-9 cursor-pointer place-items-center rounded-full bg-white ring-1 ring-slate-200" title="{{ __('Custom colour') }}">
                        <x-ui.icon name="plus" class="size-4 text-slate-500" />
                        <input type="color" class="absolute inset-0 size-full cursor-pointer opacity-0" x-model="color">
                    </label>
                </div>

                <div class="flex items-center gap-4 rounded-xl bg-slate-50 p-4 ring-1 ring-slate-200/70">
                    <span class="text-sm text-slate-500">{{ __('Preview') }}</span>
                    <span class="inline-flex h-10 items-center rounded-xl px-4 text-sm font-semibold text-white shadow-sm" x-bind:style="'background-color:' + color">{{ __('Join a class') }}</span>
                    <span class="font-mono text-xs text-slate-400" x-text="color"></span>
                </div>

                @error('brand_color')
                    <p class="text-sm text-red-600">{{ $message }}</p>
                @enderror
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

    @php
        $zoomKeys = \App\Services\Zoom\ZoomCredentials::for($teacher);
        $hasOwnKeys = $teacher->zoom_account_id && $teacher->zoom_client_id && $teacher->zoom_client_secret;
    @endphp
    <div id="zoom" class="mx-auto mt-6 max-w-3xl scroll-mt-24">
        <x-ui.card :title="__('Zoom')" :description="__('Your Zoom Server-to-Server OAuth app (marketplace.zoom.us → Develop → Build App). With it, NexoraLMS makes a Zoom meeting for every class day 14 days before, and changes or deletes it when the day changes.')">
            @error('zoom')
                <div class="mb-4 flex items-center gap-2 rounded-xl bg-red-50 px-4 py-3 text-sm text-red-700 ring-1 ring-red-200"><x-ui.icon name="alert" class="size-5 shrink-0" /> {{ $message }}</div>
            @enderror

            <div class="mb-5 flex flex-wrap items-center gap-2 text-sm">
                @if ($hasOwnKeys)
                    <x-ui.badge color="green">{{ __('Keys saved') }}</x-ui.badge>
                    @if ($teacher->zoom_checked_at)
                        <span class="text-slate-500">{{ __('Checked :when', ['when' => $teacher->zoom_checked_at->diffForHumans()]) }}</span>
                    @else
                        <span class="text-amber-700">{{ __('Not checked yet') }}</span>
                    @endif
                @elseif ($zoomKeys?->fromEnv)
                    <x-ui.badge color="amber">{{ __('Using .env keys (this computer only)') }}</x-ui.badge>
                @else
                    <x-ui.badge>{{ __('Not connected: Zoom links are pasted by hand') }}</x-ui.badge>
                @endif
            </div>

            <form method="POST" action="{{ route('manage.settings.zoom') }}" class="space-y-5" autocomplete="off">
                @csrf
                @method('PUT')
                <div class="grid gap-5 sm:grid-cols-3">
                    <x-ui.input name="zoom_account_id" :label="__('Account ID')" :placeholder="$hasOwnKeys ? '••••••••' : null" autocomplete="off" />
                    <x-ui.input name="zoom_client_id" :label="__('Client ID')" :placeholder="$hasOwnKeys ? '••••••••' : null" autocomplete="off" />
                    <x-ui.input name="zoom_client_secret" type="password" :label="__('Client Secret')" :placeholder="$hasOwnKeys ? '••••••••' : null" autocomplete="new-password" />
                </div>
                <x-ui.input name="zoom_webhook_secret" type="password" :label="__('Secret Token (for event notifications)')" :placeholder="$teacher->zoom_webhook_secret ? '••••••••' : null" autocomplete="new-password"
                    :hint="__('From the app\'s Features page. Event notification URL: :url', ['url' => route('tenant.zoom.webhook')])" />
                <x-ui.input name="zoom_email" type="email" :label="__('Zoom email for classes without a teacher')" :value="auth()->user()->zoom_email" class="max-w-md"
                    :hint="__('Classes of an institute teacher use that teacher\'s Zoom email (Teachers & staff). Empty: the Zoom account owner.')" />
                <p class="text-xs text-slate-500">{{ __('Keys are stored encrypted and never shown again. Leave a field empty to keep the saved key.') }}</p>
                <div class="flex flex-wrap gap-2">
                    <x-ui.button icon="check">{{ __('Save Zoom settings') }}</x-ui.button>
                    @if ($hasOwnKeys)
                        <x-ui.button type="submit" name="remove" value="1" variant="ghost" onclick="return confirm(@js(__('Remove the Zoom keys?')))">{{ __('Remove keys') }}</x-ui.button>
                    @endif
                </div>
            </form>

            @if ($zoomKeys)
                <form method="POST" action="{{ route('manage.settings.zoom.test') }}" class="mt-4 border-t border-slate-100 pt-4">
                    @csrf
                    <x-ui.button variant="secondary" icon="video">{{ __('Test connection') }}</x-ui.button>
                </form>
            @endif
        </x-ui.card>
    </div>
</x-layouts.manage>
