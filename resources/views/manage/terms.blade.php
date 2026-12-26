<x-layouts.auth :teacher="$site" :title="__('Terms of service')"
    :subtitle="$site->terms_version ? __('The terms changed. Please read and agree to keep using the panel.') : __('Before you start, please read and agree.')"
    :panel-title="__('One last step.')" :panel-text="__('Agree to the terms and pricing to use your panel.')">
    <form method="POST" action="{{ route('manage.terms.accept') }}" class="space-y-5">
        @csrf
        <div class="max-h-72 overflow-y-auto whitespace-pre-line rounded-2xl bg-white p-4 text-sm leading-relaxed text-slate-700 ring-1 ring-slate-200">{{ $terms['text'] }}</div>
        @include('manage.partials.agree', ['pricing' => $pricing])
        <x-ui.button block size="lg" icon="check">{{ __('Agree and continue') }}</x-ui.button>
    </form>
    <form method="POST" action="{{ route('manage.logout') }}" class="mt-4 text-center">
        @csrf
        <button class="text-sm text-slate-500 hover:text-slate-800">{{ __('Log out') }}</button>
    </form>
</x-layouts.auth>
