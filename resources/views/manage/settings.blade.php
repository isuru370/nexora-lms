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
        $hasOwnKeys = \App\Services\Zoom\ZoomKeys::has($teacher);
        $institute = $teacher->isInstitute();
        $mode = old('zoom_mode', $teacher->zoomMode());
        $modes = [
            'shared' => [
                'title' => __('1. One Zoom account for everyone'),
                'tag' => __('Cheapest: one licence'),
                'points' => [
                    __('Every class meeting is made on the institute\'s Zoom account.'),
                    __('Teachers press Start in their panel and host the class. They do not need the Zoom password.'),
                    __('One Zoom user can run only one meeting at a time: two classes at the same time will not both run.'),
                ],
            ],
            'users' => [
                'title' => __('2. One account, a Zoom user for each teacher'),
                'tag' => __('Best when classes run at the same time'),
                'points' => [
                    __('In Zoom (User Management → Users → Add users) add each teacher to the institute\'s account. Each needs a licence.'),
                    __('Put that email as the teacher\'s Zoom email in Teachers & staff. Their meetings are made for them.'),
                    __('Classes at the same time work. A teacher with no Zoom email uses the Zoom email below, or the account owner.'),
                ],
            ],
            'own' => [
                'title' => __('3. Each teacher\'s own Zoom account'),
                'tag' => __('The teacher pays for their Zoom'),
                'points' => [
                    __('Each teacher adds their own Zoom app keys under My Zoom in their panel. Their meetings are made on their account.'),
                    __('A teacher who has not added keys uses the institute\'s keys below (if any), or pastes the link for their schedule.'),
                    __('Students still join only through the Join button; nobody sees the link.'),
                ],
            ],
        ];
    @endphp
    <div id="zoom" class="mx-auto mt-6 max-w-3xl scroll-mt-24">
        <x-ui.card :title="__('Zoom')" :description="__('With Zoom keys, NexoraLMS makes a Zoom meeting for every class day 14 days before, and changes or deletes it when the day changes. Without keys, Zoom links are pasted by hand.')">
            @error('zoom')
                <div class="mb-4 flex items-center gap-2 rounded-xl bg-red-50 px-4 py-3 text-sm text-red-700 ring-1 ring-red-200"><x-ui.icon name="alert" class="size-5 shrink-0" /> {{ $message }}</div>
            @enderror

            <form method="POST" action="{{ route('manage.settings.zoom') }}" class="space-y-6" autocomplete="off" x-data="{ mode: @js($mode) }">
                @csrf
                @method('PUT')

                @if ($institute)
                    <fieldset>
                        <legend class="text-sm font-semibold text-slate-900">{{ __('How do your teachers use Zoom?') }}</legend>
                        <p class="mt-0.5 text-sm text-slate-500">{{ __('You can change this later. Meetings already made stay where they are.') }}</p>
                        <div class="mt-3 space-y-3">
                            @foreach ($modes as $value => $m)
                                <label class="flex cursor-pointer gap-3 rounded-2xl p-4 ring-1 transition"
                                       x-bind:class="mode === '{{ $value }}' ? 'bg-accent-50/60 ring-2 ring-accent-500' : 'ring-slate-200 hover:bg-slate-50'">
                                    <input type="radio" name="zoom_mode" value="{{ $value }}" x-model="mode" class="mt-1 size-4 border-slate-300 text-accent-600 focus:ring-accent-500">
                                    <span class="min-w-0">
                                        <span class="flex flex-wrap items-center gap-2">
                                            <span class="font-semibold text-slate-900">{{ $m['title'] }}</span>
                                            <x-ui.badge color="ink">{{ $m['tag'] }}</x-ui.badge>
                                        </span>
                                        <ul class="mt-1.5 list-disc space-y-0.5 pl-4 text-sm text-slate-600">
                                            @foreach ($m['points'] as $point)
                                                <li>{{ $point }}</li>
                                            @endforeach
                                        </ul>
                                    </span>
                                </label>
                            @endforeach
                        </div>
                    </fieldset>
                @endif

                <div class="{{ $institute ? 'border-t border-slate-100 pt-6' : '' }}">
                    <p class="text-sm font-semibold text-slate-900">{{ $institute ? __('Institute Zoom keys') : __('Your Zoom keys') }}</p>
                    @if ($institute)
                        <p class="mb-3 mt-0.5 text-sm text-slate-500" x-text="mode === 'own' ? @js(__('Optional in this way: used for classes of teachers with no keys of their own, and classes with no teacher.')) : @js(__('Needed: the meetings are made on this account.'))"></p>
                    @else
                        <div class="mb-3"></div>
                    @endif
                    @include('manage.zoom._status', ['owner' => $teacher, 'keys' => $zoomKeys])
                    @include('manage.zoom._keys', ['owner' => $teacher])
                </div>

                <div x-show="mode !== 'shared'">
                    <x-ui.input name="zoom_email" type="email" :label="$institute ? __('Zoom email for classes without a teacher') : __('Your Zoom email')" :value="auth()->user()->zoom_email" class="max-w-md"
                        :hint="__('The Zoom user the meetings are made for. Empty: the Zoom account owner.')" />
                </div>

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

        @if ($institute && $zoomTeachers->isNotEmpty())
            <x-ui.card class="mt-6" :title="__('Your teachers and Zoom')" :description="__('Where each teacher\'s class meetings are made, with the way chosen above.')" :padding="false">
                @foreach ($zoomTeachers as $t)
                    @php
                        $own = \App\Services\Zoom\ZoomKeys::has($t);
                        [$color, $text] = match (true) {
                            $teacher->zoomMode() === 'own' && $own => [$t->zoom_checked_at ? 'green' : 'amber', $t->zoom_checked_at ? __('Own Zoom account') : __('Own keys, not checked yet')],
                            $teacher->zoomMode() === 'own' && $zoomKeys !== null => ['ink', __('No own keys yet: institute account')],
                            $teacher->zoomMode() === 'own' => ['slate', __('No keys: pastes links')],
                            $zoomKeys === null => ['slate', __('No institute keys: pastes links')],
                            $teacher->zoomMode() === 'shared' => ['ink', __('Institute account')],
                            (bool) $t->zoom_email => ['green', $t->zoom_email],
                            default => ['amber', __('No Zoom email: account owner')],
                        };
                    @endphp
                    <div class="flex flex-wrap items-center gap-3 border-b border-slate-100 px-5 py-3 last:border-0 sm:px-6">
                        <x-ui.avatar :initials="$t->initials()" size="sm" />
                        <p class="min-w-0 flex-1 truncate text-sm font-medium text-slate-900">{{ $t->name }}</p>
                        <x-ui.badge :color="$color">{{ $text }}</x-ui.badge>
                        @if ($teacher->zoomMode() === 'users')
                            <x-ui.button :href="route('manage.staff.edit', $t)" variant="ghost" size="sm">{{ __('Zoom email') }}</x-ui.button>
                        @endif
                    </div>
                @endforeach
            </x-ui.card>
        @endif
    </div>
</x-layouts.manage>
