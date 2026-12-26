<x-layouts.auth :teacher="$site" :title="__('Site locked')" :subtitle="$site->display_name"
    :panel-title="__('Your site is locked.')" :panel-text="__('Nothing was deleted. It opens again as soon as it is paid.')">
    <div class="space-y-5">
        <div class="flex items-start gap-3 rounded-2xl bg-red-50 p-4 text-sm text-red-800 ring-1 ring-red-200">
            <x-ui.icon name="alert" class="mt-0.5 size-5 shrink-0" />
            <div>
                <p class="font-semibold">{{ __('Students cannot use the site right now.') }}</p>
                <p class="mt-1">{{ $site->blocked_reason ?: __('The trial or paid time is over and it was not paid within the grace days.') }}</p>
            </div>
        </div>

        @if ($user->isOwner())
            <x-ui.button :href="route('manage.billing')" block size="lg" icon="receipt">{{ __('See the bill and how to pay') }}</x-ui.button>
        @else
            <p class="text-sm text-slate-600">{{ __('Please ask the institute owner to pay. Your classes, students and lessons are all kept.') }}</p>
        @endif

        <form method="POST" action="{{ route('manage.logout') }}" class="text-center">
            @csrf
            <button class="text-sm text-slate-500 hover:text-slate-800">{{ __('Log out') }}</button>
        </form>
    </div>
</x-layouts.auth>
