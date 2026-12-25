<x-layouts.auth
    :teacher="$currentTeacher"
    :title="__('Forgot password?')"
    :subtitle="__('Enter your mobile number or email. We send you a code.')"
    :panel-title="__('Back in a minute.')"
    :panel-text="__('Use the mobile number (or email) you registered with.')"
>
    <form method="POST" action="{{ route('student.password.send') }}" class="space-y-5">
        @csrf
        <x-ui.input name="login" :label="__('Mobile number or email')" placeholder="077 123 4567" autocomplete="username" required autofocus />
        <x-ui.button variant="brand" block size="lg">{{ __('Send code') }}</x-ui.button>
    </form>

    <x-slot:footer>
        <a href="{{ route('student.login') }}" class="font-semibold text-ink-800 hover:underline">{{ __('Back to log in') }}</a>
    </x-slot:footer>
</x-layouts.auth>
