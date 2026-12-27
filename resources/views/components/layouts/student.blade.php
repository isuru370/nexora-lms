{{--
    Teacher site shell for students (and guests on public pages):
    mobile-first top bar with the teacher's brand, bottom tab bar on phones.
--}}
@props(['title'])

@php
    $teacher = app(\App\Tenancy\CurrentTeacher::class)->require();
    $student = \App\Support\CurrentStudent::get();
    $user = $student ? auth()->user() : null;
    $tabs = [
        ['label' => __('Home'), 'icon' => 'home', 'route' => 'student.dashboard', 'match' => 'student.dashboard'],
        ['label' => __('Classes'), 'icon' => 'book', 'route' => 'student.classes', 'match' => ['student.classes', 'tenant.offerings.*', 'tenant.lessons.*']],
        ['label' => __('Live'), 'icon' => 'video', 'route' => 'student.live', 'match' => 'student.live*'],
        ['label' => __('Payments'), 'icon' => 'wallet', 'route' => 'student.payments', 'match' => 'student.payments*'],
    ];
@endphp

<x-layouts.base :title="$title" :brand="$teacher->display_name" style="--color-brand: {{ $teacher->brandColor() }}">
    <div @class(['min-h-full', 'pb-20 sm:pb-0' => $user])>
        <header class="sticky top-0 z-30 border-b border-slate-200/70 bg-white/85 backdrop-blur">
            <div class="mx-auto flex h-16 max-w-6xl items-center gap-4 px-4 sm:px-6 lg:px-8 2xl:max-w-7xl">
                <a href="{{ $user ? route('student.dashboard') : route('tenant.home') }}" class="min-w-0">
                    <x-teacher.brand :teacher="$teacher" />
                </a>

                @if ($user)
                    <nav class="ml-6 hidden flex-1 items-center gap-1 sm:flex">
                        @foreach ($tabs as $tab)
                            @if ($tab['route'])
                                <a href="{{ route($tab['route']) }}" @class([
                                    'rounded-lg px-3 py-2 text-sm font-medium transition',
                                    'bg-slate-100 text-slate-900' => request()->routeIs($tab['match']),
                                    'text-slate-600 hover:text-slate-900' => ! request()->routeIs($tab['match']),
                                ])>{{ $tab['label'] }}</a>
                            @else
                                <span class="cursor-default rounded-lg px-3 py-2 text-sm font-medium text-slate-400" title="{{ __('Coming soon') }}">{{ $tab['label'] }}</span>
                            @endif
                        @endforeach
                    </nav>
                @endif

                <div class="ml-auto flex items-center gap-1">
                    @if ($user)
                        @php
                            $me = \App\Support\CurrentStudent::get();
                            $unreadNews = $me ? app(\App\Services\Announcements\Announcements::class)->unreadCount($me) : 0;
                        @endphp
                        <a href="{{ route('student.announcements') }}" class="relative rounded-full p-2 text-slate-500 transition hover:bg-slate-100 hover:text-slate-800"
                           title="{{ __('Announcements') }}" aria-label="{{ $unreadNews ? __(':count new announcements', ['count' => $unreadNews]) : __('Announcements') }}">
                            <x-ui.icon name="bell" class="size-5" />
                            @if ($unreadNews)
                                <span class="absolute top-0.5 right-0.5 grid h-[18px] min-w-[18px] place-items-center rounded-full bg-accent-600 px-1 text-[10px] font-bold text-white ring-2 ring-white">{{ $unreadNews > 9 ? '9+' : $unreadNews }}</span>
                            @endif
                        </a>

                        <div x-data="{ open: false }" class="relative">
                            <button type="button" class="flex items-center gap-1 rounded-full p-0.5 hover:ring-2 hover:ring-slate-200" x-on:click="open = ! open" x-on:click.outside="open = false">
                                <x-ui.avatar :src="$user->photoUrl()" :initials="$user->initials()" size="sm" color="var(--color-ink-700)" />
                            </button>
                            <div x-cloak x-show="open" x-transition.origin.top.right class="absolute right-0 mt-2 w-56 rounded-2xl bg-white p-2 shadow-float ring-1 ring-slate-200">
                                <div class="px-3 py-2">
                                    <p class="truncate text-sm font-semibold text-slate-900">{{ $user->name }}</p>
                                    <p class="truncate text-xs text-slate-500">{{ \App\Support\Phone::display($user->phone) }} · {{ $student->student_code }}</p>
                                </div>
                                <a href="{{ route('student.profile') }}" class="flex w-full items-center gap-2 rounded-xl px-3 py-2 text-sm text-slate-700 hover:bg-slate-50">
                                    <x-ui.icon name="users" class="size-4" /> {{ __('My profile') }}
                                </a>
                                <form method="POST" action="{{ route('student.logout') }}">
                                    @csrf
                                    <button type="submit" class="flex w-full items-center gap-2 rounded-xl px-3 py-2 text-sm text-slate-700 hover:bg-slate-50">
                                        <x-ui.icon name="logout" class="size-4" /> {{ __('Log out') }}
                                    </button>
                                </form>
                            </div>
                        </div>
                    @else
                        <x-ui.button :href="route('student.login')" variant="ghost" size="sm">{{ __('Log in') }}</x-ui.button>
                        <x-ui.button :href="route('student.register')" variant="brand" size="sm">{{ __('Register') }}</x-ui.button>
                    @endif
                </div>
            </div>
        </header>

        {{-- Full-width, edge to edge, right under the header (home page banners). --}}
        @isset($hero)
            {{ $hero }}
        @endisset

        <main class="mx-auto max-w-6xl px-4 py-6 sm:px-6 sm:py-8 lg:px-8 2xl:max-w-7xl">
            <x-ui.flash class="mb-6" />
            {{ $slot }}
        </main>

        @if ($user)
            {{-- Bottom tab bar (phones) --}}
            <nav class="fixed inset-x-0 bottom-0 z-30 border-t border-slate-200 bg-white/95 backdrop-blur sm:hidden">
                <div class="grid grid-cols-4">
                    @foreach ($tabs as $tab)
                        @php
                            $active = $tab['route'] && request()->routeIs($tab['match']);
                        @endphp
                        @if ($tab['route'])
                            <a href="{{ route($tab['route']) }}" @class(['flex flex-col items-center gap-1 py-2.5 text-[11px] font-medium', 'text-brand' => $active, 'text-slate-500' => ! $active])>
                                <x-ui.icon :name="$tab['icon']" class="size-5" />
                                {{ $tab['label'] }}
                            </a>
                        @else
                            <span class="flex flex-col items-center gap-1 py-2.5 text-[11px] font-medium text-slate-300">
                                <x-ui.icon :name="$tab['icon']" class="size-5" />
                                {{ $tab['label'] }}
                            </span>
                        @endif
                    @endforeach
                </div>
            </nav>
        @endif
    </div>
</x-layouts.base>
