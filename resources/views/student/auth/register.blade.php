<x-layouts.auth
    :teacher="$currentTeacher"
    :title="__('Create your account')"
    :subtitle="__('It takes about a minute.')"
    :panel-title="__('Join :name\'s classes.', ['name' => $currentTeacher->display_name])"
    :panel-text="__('Register once, then pick your class and pay online.')"
>
    <form method="POST" action="{{ route('student.register.store') }}" class="space-y-5">
        @csrf

        <x-ui.input name="name" :label="__('Full name')" autocomplete="name" required autofocus />
        <x-ui.input name="phone" type="tel" :label="__('Mobile number')" placeholder="077 123 4567" inputmode="tel" autocomplete="tel"
            :hint="__('We send a code to this number. A brother or sister may use the same number.')" required />
        <x-ui.input name="email" type="email" :label="__('Email')" autocomplete="email"
            :hint="__('Optional. If you add one, we send a code to check it, and you can log in with it too.')" />

        <div class="grid gap-5 sm:grid-cols-2">
            <x-ui.input name="school" :label="__('School')" :hint="__('Optional')" />
            <x-ui.input name="grade" :label="__('Grade / batch')" :placeholder="__('e.g. 2027 A/L')" :hint="__('Optional')" />
        </div>

        <x-ui.input name="password" type="password" :label="__('Password')" :hint="__('At least 8 characters.')" autocomplete="new-password" required />
        <x-ui.input name="password_confirmation" type="password" :label="__('Confirm password')" autocomplete="new-password" required />

        @php $joinSite = app(\App\Tenancy\CurrentTeacher::class)->require(); @endphp
        @if ($joinSite->asksAdmission())
            <p class="rounded-xl bg-accent-50 px-4 py-3 text-sm text-accent-900 ring-1 ring-accent-100">
                {{ __('Admission fee: :fee, once only, with your first payment.', ['fee' => \App\Support\Money::lkr($joinSite->admission_fee)]) }}
                @if ($joinSite->admission_note) <span class="block text-xs text-accent-800/80">{{ $joinSite->admission_note }}</span> @endif
            </p>
        @endif
                <x-ui.button variant="brand" block size="lg">{{ __('Continue') }}</x-ui.button>
    </form>

    <x-slot:footer>
        {{ __('Already registered?') }}
        <a href="{{ route('student.login') }}" class="font-semibold text-ink-800 hover:underline">{{ __('Log in') }}</a>
    </x-slot:footer>
</x-layouts.auth>
