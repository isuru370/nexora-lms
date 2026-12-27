@php
    $editing = $member->exists;
    $isTeacher = $member->role === \App\Enums\Role::Instructor;
    $title = $editing
        ? $member->name
        : ($isTeacher ? __('Add teacher') : __('Add assistant'));
@endphp

<x-layouts.manage :title="$title" :subtitle="$editing ? $member->roleLabel() : null">
    <form method="POST" enctype="multipart/form-data"
        action="{{ $editing ? route('manage.staff.update', $member) : route('manage.staff.store') }}"
        class="mx-auto max-w-3xl space-y-6"
        x-data="staffLookup(@js(route('manage.staff.lookup')), @js(! $editing))">
        @csrf
        @if ($editing)
            @method('PUT')
        @else
            <input type="hidden" name="role" value="{{ $member->role->value }}">
        @endif

        <x-ui.card :title="__('Login')" :description="$editing
            ? __('They log in with this email or mobile number.')
            : __('They get an email with a link to accept and set their own password. Nothing happens until they open it.')">
            <div class="grid gap-5 sm:grid-cols-2">
                <x-ui.input name="email" type="email" :label="__('Email')" :value="$member->email" required
                    x-on:change="check($event.target.value, null)" />
                <x-ui.input name="phone" type="tel" :label="__('Mobile number')" :value="\App\Support\Phone::display($member->phone)"
                    placeholder="077 123 4567" inputmode="tel" required
                    x-on:change="check(null, $event.target.value)" />
            </div>

            <div x-cloak x-show="found" class="mt-4 flex gap-3 rounded-xl bg-blue-50 p-4 text-sm text-blue-900 ring-1 ring-blue-200">
                <x-ui.icon name="sparkles" class="size-5 shrink-0" />
                <p>
                    <span x-show="site" x-text="@js(__('This teacher already has their own teacher site:')) + ' ' + site + '.'"></span>
                    <span x-show="! site">{{ __('This teacher already has an account on this system.') }}</span>
                    {{ __('If you leave the photo, subjects and description empty, they are copied from there. Their classes, students and payments there are not shared with you.') }}
                </p>
            </div>
        </x-ui.card>

        <x-ui.card :title="__('Profile')" :description="$isTeacher ? __('Shown to students next to this teacher\'s classes.') : null">
            <div class="space-y-6">
                <x-ui.image-upload name="photo" :label="__('Photo')" shape="circle" :current="$member->photoUrl()" :hint="__('Square photo works best. Up to 2 MB.')" />

                <div class="grid gap-5 sm:grid-cols-2">
                    <x-ui.input name="name" :label="__('Name')" :value="$member->name" required />
                    <x-ui.input name="subject_line" :label="__('Subjects')" :value="$member->subject_line" :placeholder="__('e.g. A/L Physics · Sinhala medium')" />
                </div>

                @if ($isTeacher)
                    @php $zoomMode = app(\App\Tenancy\CurrentTeacher::class)->require()->zoomMode(); @endphp
                    @if ($zoomMode === 'users')
                        <x-ui.input name="zoom_email" type="email" :label="__('Zoom email')" :value="$member->zoom_email"
                            :hint="__('The Zoom user (in the institute\'s Zoom account) this teacher\'s meetings are made for. Teachers teaching at the same time need different Zoom users.')" />
                    @else
                        <p class="rounded-xl bg-slate-50 px-4 py-3 text-sm text-slate-600 ring-1 ring-slate-200/70">
                            {{ $zoomMode === 'shared'
                                ? __('Zoom: every meeting is made on the institute\'s account (Settings → Zoom). No Zoom email is needed.')
                                : __('Zoom: this teacher adds their own Zoom keys under My Zoom in their panel (Settings → Zoom).') }}
                        </p>
                    @endif
                    <x-ui.textarea name="bio" :label="__('Short description')" :value="$member->bio" :max="300" :hint="__('One or two lines, on the teacher\'s card.')" />
                @endif
            </div>
        </x-ui.card>

        @if ($isTeacher)
            <x-ui.card :title="__('Teacher page')" :description="__('A page students and visitors open from Our teachers: banner, about, classes and free videos. The teacher can change this too (My profile).')">
                @include('manage.staff._profile', ['member' => $member])
                <div class="mt-6 border-t border-slate-100 pt-5">
                    <x-ui.toggle name="show_on_site" :checked="old('show_on_site', $member->show_on_site ?? true)"
                        :label="__('Show on the site')" :hint="__('Off: the teacher is not in Our teachers and the page is hidden.')" />
                    @if ($member->profileUrl())
                        <a href="{{ $member->profileUrl() }}" target="_blank" class="mt-3 inline-flex items-center gap-1.5 text-sm font-medium text-accent-700 hover:underline">
                            <x-ui.icon name="external" class="size-4" /> {{ __('Open the teacher page') }}
                        </a>
                    @endif
                </div>
            </x-ui.card>
        @endif

        <x-ui.card :title="__('What can they do?')">
            <div class="space-y-5">
                <x-ui.toggle name="permissions[lessons]" :checked="$member->permissions['lessons'] ?? false"
                    :label="$isTeacher ? __('Their own classes and lessons') : __('All classes and lessons')"
                    :hint="$isTeacher ? __('Create classes, add recordings and choose who can watch, for the classes you give them.') : null" />
                <x-ui.toggle name="permissions[students]" :checked="$member->permissions['students'] ?? false"
                    :label="$isTeacher ? __('Students of their classes') : __('Students')"
                    :hint="$isTeacher ? __('See them (without mobile numbers), give a free month or temporary access, block.') : __('See all students, edit their details, give a free month or temporary access, block.')" />
                <x-ui.toggle name="permissions[payments]" :checked="$member->permissions['payments'] ?? false"
                    :label="$isTeacher ? __('Fees of their classes') : __('Check and approve payments')"
                    :hint="$isTeacher ? __('Add fee options (e.g. a special offer) and give them to students. Slips are checked by the office.') : __('Bank slips students send, cash, receipts.')" />
                @unless ($isTeacher)
                    <x-ui.toggle name="permissions[reports]" :checked="$member->permissions['reports'] ?? false"
                        :label="__('Expenses and money report')" :hint="__('Add expenses, see income, teachers\' shares and profit.')" />
                @endunless
                <x-ui.toggle name="permissions[announcements]" :checked="$member->permissions['announcements'] ?? false"
                    :label="__('Send announcements')"
                    :hint="$isTeacher ? __('To their own classes, or to students of them.') : __('To every student, some classes or chosen students.')" />
            </div>
        </x-ui.card>

        <div class="sticky bottom-0 -mx-4 flex justify-end gap-3 border-t border-slate-200/70 bg-slate-50/90 px-4 py-4 backdrop-blur sm:mx-0 sm:rounded-2xl sm:border sm:px-5">
            <x-ui.button :href="route('manage.staff.index')" variant="secondary">{{ __('Cancel') }}</x-ui.button>
            <x-ui.button icon="check">{{ $editing ? __('Save changes') : __('Add and send link') }}</x-ui.button>
        </div>
    </form>

    <script>
        function staffLookup(url, enabled) {
            return {
                found: false,
                site: null,
                email: null,
                phone: null,
                async check(email, phone) {
                    if (! enabled) return;
                    if (email !== null) this.email = email;
                    if (phone !== null) this.phone = phone;
                    const params = new URLSearchParams({ email: this.email || '', phone: this.phone || '' });
                    try {
                        const response = await fetch(url + '?' + params, { headers: { Accept: 'application/json' } });
                        const data = await response.json();
                        this.found = !! data.found;
                        this.site = data.site || null;
                    } catch (e) {
                        this.found = false;
                    }
                },
            };
        }
    </script>
</x-layouts.manage>
