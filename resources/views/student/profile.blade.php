@php
    $percent = $student->profilePercent();
    $changing = $pending['channel'] ?? null;
@endphp
<x-layouts.student :title="__('My profile')">
    <div class="mx-auto max-w-3xl space-y-6">
        {{-- Who I am --}}
        <section class="bg-hero relative overflow-hidden rounded-3xl p-6 text-white sm:p-8">
            <div class="bg-grid pointer-events-none absolute inset-0 [mask-image:radial-gradient(ellipse_at_top_right,black,transparent_70%)]"></div>
            <div class="relative flex flex-wrap items-center gap-5">
                <x-ui.avatar :src="$user->photoUrl()" :initials="$user->initials()" size="xl" class="ring-4 ring-white/20" />
                <div class="min-w-0 flex-1">
                    <h1 class="text-2xl font-semibold tracking-tight">{{ $user->name }}</h1>
                    <p class="mt-1 text-sm text-ink-100">{{ $student->student_code }} @if ($student->grade) · {{ $student->grade }} @endif</p>
                    <div class="mt-3 max-w-xs">
                        <div class="flex justify-between text-xs text-ink-100"><span>{{ __('Profile') }}</span><span>{{ $percent }}%</span></div>
                        <div class="mt-1 h-1.5 overflow-hidden rounded-full bg-white/15"><div class="h-full rounded-full bg-white" style="width: {{ $percent }}%"></div></div>
                    </div>
                </div>
            </div>
            <p class="relative mt-4 text-xs text-ink-200">{{ __('Wrong name? Ask the institute to change it.') }}</p>
        </section>

        {{-- Login: mobile and email --}}
        <x-ui.card id="login" class="scroll-mt-24" :title="__('Login')" :description="__('You log in with your mobile number or email. To change one, we send a code to the new one.')">
            <dl class="space-y-3 text-sm">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <dt class="text-slate-500">{{ __('Mobile number') }}</dt>
                    <dd class="font-medium text-slate-900">{{ \App\Support\Phone::display($user->phone) }}
                        @if ($user->phone_verified_at) <x-ui.icon name="check-circle" class="inline size-4 text-emerald-600" /> @endif</dd>
                </div>
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <dt class="text-slate-500">{{ __('Email') }}</dt>
                    <dd class="font-medium text-slate-900">{{ $user->email ?: __('None') }}
                        @if ($user->email && $user->email_verified_at) <x-ui.icon name="check-circle" class="inline size-4 text-emerald-600" /> @endif</dd>
                </div>
            </dl>

            @if ($changing)
                {{-- Step 2: the code --}}
                <form method="POST" action="{{ route('student.profile.contact.confirm') }}" class="mt-5 space-y-4 rounded-2xl bg-accent-50/60 p-4 ring-1 ring-accent-100">
                    @csrf
                    <p class="text-sm text-slate-700">
                        {{ __('Enter the code we sent to :to.', ['to' => $changing === 'sms' ? \App\Support\Phone::display($pending['value']) : $pending['value']]) }}
                    </p>
                    <x-ui.input name="code" inputmode="numeric" autocomplete="one-time-code" :label="__('Code')" class="max-w-40" required autofocus />
                    <div class="flex flex-wrap gap-2">
                        <x-ui.button icon="check">{{ __('Confirm') }}</x-ui.button>
                        <x-ui.button type="submit" form="cancel-change" variant="ghost">{{ __('Cancel') }}</x-ui.button>
                    </div>
                </form>
                <form id="cancel-change" method="POST" action="{{ route('student.profile.contact.cancel') }}">@csrf @method('DELETE')</form>
            @else
                {{-- Step 1: password + the new one --}}
                <div class="mt-5 border-t border-slate-100 pt-5" x-data="{ open: @js(old('channel')) }">
                    <div class="flex flex-wrap gap-2" x-show="! open">
                        <x-ui.button type="button" variant="secondary" size="sm" icon="phone" x-on:click="open = 'sms'">{{ __('Change mobile number') }}</x-ui.button>
                        <x-ui.button type="button" variant="secondary" size="sm" x-on:click="open = 'email'">{{ $user->email ? __('Change email') : __('Add an email') }}</x-ui.button>
                        @if ($user->email)
                            <x-ui.button type="button" variant="ghost" size="sm" x-on:click="open = 'remove'">{{ __('Remove email') }}</x-ui.button>
                        @endif
                    </div>

                    <form x-cloak x-show="open === 'sms' || open === 'email'" method="POST" action="{{ route('student.profile.contact') }}" class="space-y-4">
                        @csrf
                        <input type="hidden" name="channel" x-bind:value="open">
                        <div x-show="open === 'sms'"><x-ui.input name="phone" type="tel" inputmode="tel" :label="__('New mobile number')" placeholder="077 123 4567" class="max-w-sm" /></div>
                        <div x-show="open === 'email'"><x-ui.input name="email" type="email" :label="__('New email')" class="max-w-sm" /></div>
                        <x-ui.input name="password" type="password" :label="__('Your password')" autocomplete="current-password" class="max-w-sm" required />
                        <div class="flex flex-wrap gap-2">
                            <x-ui.button icon="arrow-right">{{ __('Send the code') }}</x-ui.button>
                            <x-ui.button type="button" variant="ghost" x-on:click="open = null">{{ __('Cancel') }}</x-ui.button>
                        </div>
                    </form>

                    @if ($user->email)
                        <form x-cloak x-show="open === 'remove'" method="POST" action="{{ route('student.profile.email.remove') }}" class="space-y-4">
                            @csrf @method('DELETE')
                            <p class="text-sm text-slate-600">{{ __('After this you log in with your mobile number only.') }}</p>
                            <x-ui.input name="password" type="password" :label="__('Your password')" autocomplete="current-password" class="max-w-sm" required />
                            <div class="flex flex-wrap gap-2">
                                <x-ui.button variant="danger">{{ __('Remove email') }}</x-ui.button>
                                <x-ui.button type="button" variant="ghost" x-on:click="open = null">{{ __('Cancel') }}</x-ui.button>
                            </div>
                        </form>
                    @endif
                </div>
            @endif
        </x-ui.card>

        {{-- Profile --}}
        <form method="POST" action="{{ route('student.profile.update') }}" enctype="multipart/form-data" class="space-y-6">
            @csrf
            @method('PUT')
            <x-ui.card :title="__('My details')" :description="__('Only the institute sees these. Teachers see your name, photo, school and grade only.')">
                <div class="mb-6">
                    <x-ui.image-upload name="photo" :label="__('Photo')" shape="circle" :current="$user->photoUrl()" :hint="__('A clear photo of your face. Up to 4 MB.')" />
                </div>
                @include('student.profile._fields', ['student' => $student])
            </x-ui.card>
            <div class="flex justify-end">
                <x-ui.button icon="check">{{ __('Save') }}</x-ui.button>
            </div>
        </form>
    </div>
</x-layouts.student>
