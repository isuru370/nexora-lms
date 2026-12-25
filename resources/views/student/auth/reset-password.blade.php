@php
    $to = $reset['channel'] === 'email' ? $reset['destination'] : \App\Support\Phone::display($reset['destination']);
@endphp

<x-layouts.auth
    :teacher="$currentTeacher"
    :title="$verified ? __('New password') : __('Enter the code')"
    :subtitle="$verified ? __('Choose a new password.') : __('If :to is registered, a code is on its way.', ['to' => $to])"
    :panel-title="__('Back in a minute.')"
    :panel-text="__('The code works for :minutes minutes.', ['minutes' => config('nexora.otp.minutes')])"
>
    <form method="POST" action="{{ route('student.password.update') }}" class="space-y-5">
        @csrf

        @if (! $verified)
            <x-ui.input name="code" :label="__('Code')" inputmode="numeric" autocomplete="one-time-code" maxlength="6" required autofocus />
            <x-ui.button variant="brand" block size="lg">{{ __('Continue') }}</x-ui.button>
        @else
            @if ($accounts->count() > 1)
                <fieldset class="space-y-2">
                    <legend class="mb-2 text-sm font-medium text-slate-700">{{ __('Whose password?') }}</legend>
                    @foreach ($accounts as $account)
                        <label class="flex cursor-pointer items-center gap-3 rounded-xl bg-white p-3 ring-1 ring-slate-200 has-[:checked]:ring-2 has-[:checked]:ring-ink-500">
                            <input type="radio" name="account" value="{{ $account->id }}" @checked(old('account') == $account->id) required>
                            <span class="font-medium text-slate-900">{{ $account->name }}</span>
                            <span class="text-sm text-slate-500">{{ $account->student?->student_code }}</span>
                        </label>
                    @endforeach
                    @error('account') <p class="text-sm text-red-600">{{ $message }}</p> @enderror
                </fieldset>
            @endif

            <x-ui.input name="password" type="password" :label="__('New password')" :hint="__('At least 8 characters.')" autocomplete="new-password" required />
            <x-ui.input name="password_confirmation" type="password" :label="__('Confirm password')" autocomplete="new-password" required />
            <x-ui.button variant="brand" block size="lg">{{ __('Save password') }}</x-ui.button>
        @endif
    </form>

    <x-slot:footer>
        <a href="{{ route('student.password.request') }}" class="font-semibold text-ink-800 hover:underline">{{ __('Start again') }}</a>
    </x-slot:footer>
</x-layouts.auth>
