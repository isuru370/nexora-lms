<x-layouts.auth
    :teacher="$currentTeacher"
    :title="__('New password')"
    :subtitle="__('Hello :name, choose a new password.', ['name' => $user->name])"
    :panel-title="__('Back in a minute.')"
    :panel-text="__('Then log in with your mobile number and this password.')"
>
    <form method="POST" action="{{ $action }}" class="space-y-5">
        @csrf
        <x-ui.input name="password" type="password" :label="__('New password')" :hint="__('At least 8 characters.')" autocomplete="new-password" required autofocus />
        <x-ui.input name="password_confirmation" type="password" :label="__('Confirm password')" autocomplete="new-password" required />
        <x-ui.button variant="brand" block size="lg">{{ __('Save password and log in') }}</x-ui.button>
    </form>
</x-layouts.auth>
