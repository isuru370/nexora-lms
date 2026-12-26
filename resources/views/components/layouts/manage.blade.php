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
        <x-ui.nav-link icon="megaphone" soon>{{ __('Announcements') }}</x-ui.nav-link>

        <p class="px-3 pt-5 pb-2 text-[11px] font-semibold uppercase tracking-wider text-ink-400">{{ __('Students & money') }}</p>
        @if (auth()->user()->hasPermission('students'))
            <x-ui.nav-link :href="route('manage.students.index')" icon="users" :active="request()->routeIs('manage.students.*')">{{ __('Students') }}</x-ui.nav-link>
        @endif
        <x-ui.nav-link icon="wallet" soon>{{ __('Payments') }}</x-ui.nav-link>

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

    {{ $slot }}
</x-layouts.panel>
