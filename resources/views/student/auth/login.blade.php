<x-layouts.auth
    :teacher="$currentTeacher"
    :title="__('Welcome back')"
    :subtitle="__('Log in with your mobile number or email.')"
    :panel-title="__('Your classes, lessons and payments.')"
    :panel-text="__('Watch lessons, join live classes and pay fees — all from one place.')"
>
    <form method="POST" action="{{ route('student.login.store') }}" class="space-y-5">
        @csrf

        <x-ui.input name="login" :label="__('Mobile number or email')" placeholder="077 123 4567" autocomplete="username" required autofocus />
        <x-ui.input name="password" type="password" :label="__('Password')" autocomplete="current-password" required />
        <p class="-mt-2 text-right text-sm">
            <a href="{{ route('student.password.request') }}" class="font-medium text-ink-700 hover:underline">{{ __('Forgot password?') }}</a>
        </p>

        <label class="flex items-center gap-2 text-sm text-slate-600">
            <input type="checkbox" name="remember" value="1" checked class="size-4 rounded border-slate-300 text-ink-900 focus:ring-ink-500">
            {{ __('Keep me logged in') }}
        </label>

        <x-ui.button variant="brand" block size="lg">{{ __('Log in') }}</x-ui.button>
    </form>

    <x-slot:footer>
        {{ __('New here?') }}
        <a href="{{ route('student.register') }}" class="font-semibold text-ink-800 hover:underline">{{ __('Create an account') }}</a>
    </x-slot:footer>
</x-layouts.auth>
