<x-layouts.auth
    :teacher="$currentTeacher"
    :title="__('Enter the code')"
    :subtitle="__('We sent a 6-digit code to :phone.', ['phone' => \App\Support\Phone::display($pending['phone'])])"
    :panel-title="__('Almost there.')"
    :panel-text="__('The code checks that the number is yours. It works for :minutes minutes.', ['minutes' => config('nexora.otp.minutes')])"
>
    <form method="POST" action="{{ route('student.register.verify.store') }}" class="space-y-5">
        @csrf

        @if (! ($pending['phone_ok'] ?? false))
            <x-ui.input name="phone_code" :label="__('Code sent to your mobile')" inputmode="numeric" autocomplete="one-time-code" maxlength="6" required autofocus />
        @else
            <p class="flex items-center gap-2 text-sm text-emerald-700"><x-ui.icon name="check-circle" class="size-4" /> {{ __('Mobile number checked.') }}</p>
        @endif

        @if ($pending['email'])
            <x-ui.input name="email_code" :label="__('Code sent to :email', ['email' => $pending['email']])" inputmode="numeric" autocomplete="one-time-code" maxlength="6" required />
        @endif

        <x-ui.button variant="brand" block size="lg">{{ __('Create account') }}</x-ui.button>
    </form>

    <div class="mt-5 flex flex-wrap justify-center gap-x-4 gap-y-2 text-sm">
        @if (! ($pending['phone_ok'] ?? false))
            <form method="POST" action="{{ route('student.register.resend') }}">
                @csrf
                <input type="hidden" name="channel" value="sms">
                <button class="font-medium text-ink-700 hover:underline">{{ __('Send a new mobile code') }}</button>
            </form>
        @endif
        @if ($pending['email'])
            <form method="POST" action="{{ route('student.register.resend') }}">
                @csrf
                <input type="hidden" name="channel" value="email">
                <button class="font-medium text-ink-700 hover:underline">{{ __('Send a new email code') }}</button>
            </form>
        @endif
    </div>

    <x-slot:footer>
        {{ __('Wrong number or email?') }}
        <a href="{{ route('student.register') }}" class="font-semibold text-ink-800 hover:underline">{{ __('Change details') }}</a>
    </x-slot:footer>
</x-layouts.auth>
