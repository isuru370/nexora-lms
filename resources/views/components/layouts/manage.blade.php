@props(['title', 'subtitle' => null])

@php
    $teacher = app(\App\Tenancy\CurrentTeacher::class)->require();
@endphp

<x-layouts.panel :title="$title" :subtitle="$subtitle" :brand-color="$teacher->brandColor()" :page-title="$teacher->display_name" logout-route="manage.logout">
    <x-slot:brand>
        <a href="{{ route('manage.dashboard') }}" class="min-w-0">
            <x-teacher.brand :teacher="$teacher" dark :subtitle="$teacher->isInstitute() ? auth()->user()->roleLabel() : __('Teacher panel')" />
        </a>
    </x-slot:brand>

    <x-slot:nav>
        <x-ui.nav-link :href="route('manage.dashboard')" icon="layout" :active="request()->routeIs('manage.dashboard')">{{ __('Dashboard') }}</x-ui.nav-link>

        <p class="px-3 pt-5 pb-2 text-[11px] font-semibold uppercase tracking-wider text-ink-400">{{ __('Teaching') }}</p>
        @if (auth()->user()->hasPermission('lessons'))
            <x-ui.nav-link :href="route('manage.classes.index')" icon="book" :active="request()->routeIs('manage.classes.*', 'manage.lessons.*')">{{ __('Classes & lessons') }}</x-ui.nav-link>
        @endif
        @if (auth()->user()->hasPermission('lessons'))
            <x-ui.nav-link :href="route('manage.live.index')" icon="video" :active="request()->routeIs('manage.live.*')">{{ __('Live classes') }}</x-ui.nav-link>
        @else
            <x-ui.nav-link icon="video" soon>{{ __('Live classes') }}</x-ui.nav-link>
        @endif
        @if (auth()->user()->isInstructor())
            <x-ui.nav-link :href="route('manage.my-profile')" icon="users" :active="request()->routeIs('manage.my-profile*')">{{ __('My profile') }}</x-ui.nav-link>
        @endif
        @if (auth()->user()->isInstructor() && $teacher->zoomMode() === 'own')
            <x-ui.nav-link :href="route('manage.my-zoom')" icon="settings" :active="request()->routeIs('manage.my-zoom*')">{{ __('My Zoom') }}</x-ui.nav-link>
        @endif
        @if (auth()->user()->hasPermission('announcements'))
            <x-ui.nav-link :href="route('manage.announcements.index')" icon="megaphone" :active="request()->routeIs('manage.announcements.*')">{{ __('Announcements') }}</x-ui.nav-link>
        @endif

        <p class="px-3 pt-5 pb-2 text-[11px] font-semibold uppercase tracking-wider text-ink-400">{{ __('Students & money') }}</p>
        @if (auth()->user()->hasPermission('students'))
            <x-ui.nav-link :href="route('manage.students.index')" icon="users" :active="request()->routeIs('manage.students.*')">{{ __('Students') }}</x-ui.nav-link>
        @endif
        @if (! auth()->user()->isInstructor() && auth()->user()->hasPermission('payments'))
            @php $pendingSlips = \App\Models\Payment::query()->pending()->count(); @endphp
            <x-ui.nav-link :href="route('manage.payments.index')" icon="wallet" :active="request()->routeIs('manage.payments.*')">
                <span class="flex items-center justify-between gap-2">{{ __('Payments') }}
                    @if ($pendingSlips)
                        <span class="rounded-full bg-amber-400 px-2 py-0.5 text-[11px] font-bold text-amber-950">{{ $pendingSlips }}</span>
                    @endif
                </span>
            </x-ui.nav-link>
        @endif
        @if (! auth()->user()->isInstructor() && auth()->user()->hasPermission('reports'))
            <x-ui.nav-link :href="route('manage.reports.index')" icon="layout" :active="request()->routeIs('manage.reports.*')">{{ __('Money report') }}</x-ui.nav-link>
            <x-ui.nav-link :href="route('manage.expenses.index')" icon="card" :active="request()->routeIs('manage.expenses.*')">{{ __('Expenses') }}</x-ui.nav-link>
        @endif
        @if (auth()->user()->seesEarnings())
            <x-ui.nav-link :href="route('manage.earnings')" icon="wallet" :active="request()->routeIs('manage.earnings')">{{ __('My earnings') }}</x-ui.nav-link>
        @endif
        @if (auth()->user()->seesClassPayments())
            <x-ui.nav-link :href="route('manage.class-payments')" icon="wallet" :active="request()->routeIs('manage.class-payments')">{{ __('Payments') }}</x-ui.nav-link>
        @endif

        <p class="px-3 pt-5 pb-2 text-[11px] font-semibold uppercase tracking-wider text-ink-400">{{ __('Site') }}</p>
        <x-ui.nav-link :href="route('tenant.home')" icon="external" target="_blank">{{ __('View my site') }}</x-ui.nav-link>
        @if (auth()->user()->isOwner())
            <x-ui.nav-link :href="route('manage.staff.index')" icon="graduation" :active="request()->routeIs('manage.staff.*')">{{ $teacher->isInstitute() ? __('Teachers & staff') : __('Assistants') }}</x-ui.nav-link>
        @endif
        @if (auth()->user()->role === \App\Enums\Role::Teacher)
            <x-ui.nav-link :href="route('manage.settings')" icon="settings" :active="request()->routeIs('manage.settings*')">{{ __('Settings') }}</x-ui.nav-link>
        @endif
    </x-slot:nav>

    @isset($actions)
        <x-slot:actions>{{ $actions }}</x-slot:actions>
    @endisset

    {{-- Owner: the plan is ending, or the site is in grace. --}}
    @if (auth()->user()->isOwner() && ! request()->routeIs('manage.billing'))
        @php
            $today = now(config('nexora.display_timezone'))->startOfDay();
            $endsOn = match ($teacher->status) {
                \App\Enums\TeacherStatus::Active => $teacher->paid_until,
                \App\Enums\TeacherStatus::Grace => $teacher->grace_ends_on,
                default => null,
            };
            $daysLeft = $endsOn ? (int) $today->diffInDays($endsOn, false) : null;
        @endphp
        @if ($teacher->status === \App\Enums\TeacherStatus::Grace)
            <a href="{{ route('manage.billing') }}" class="mb-6 flex items-center gap-3 rounded-2xl bg-red-50 px-4 py-3 text-sm text-red-800 ring-1 ring-red-200 hover:bg-red-100">
                <x-ui.icon name="alert" class="size-5 shrink-0" />
                <span class="flex-1">{{ trans_choice('{0} Your site locks after today unless it is paid.|{1} Your site locks in 1 day unless it is paid.|[2,*] Your site locks in :count days unless it is paid.', max(0, $daysLeft), ['count' => $daysLeft]) }}</span>
                <span class="font-semibold">{{ __('Pay now') }} →</span>
            </a>
        @elseif ($daysLeft !== null && $daysLeft <= 7)
            <a href="{{ route('manage.billing') }}" class="mb-6 flex items-center gap-3 rounded-2xl bg-amber-50 px-4 py-3 text-sm text-amber-900 ring-1 ring-amber-200 hover:bg-amber-100">
                <x-ui.icon name="clock" class="size-5 shrink-0" />
                <span class="flex-1">{{ trans_choice('{0} Your plan ends today.|{1} Your plan ends in 1 day.|[2,*] Your plan ends in :count days.', max(0, $daysLeft), ['count' => $daysLeft]) }}</span>
                <span class="font-semibold">{{ __('See the bill') }} →</span>
            </a>
        @endif
    @endif

    {{ $slot }}
</x-layouts.panel>
