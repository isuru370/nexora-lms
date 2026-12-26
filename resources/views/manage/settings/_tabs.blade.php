{{-- Settings sections, one page each. --}}
@php
    $tabs = [
        'profile' => ['route' => 'manage.settings', 'icon' => 'users', 'label' => __('Profile'), 'hint' => __('Name, photo, logo, WhatsApp')],
        'look' => ['route' => 'manage.settings.look', 'icon' => 'sparkles', 'label' => __('Banner & colour'), 'hint' => __('Students\' banner, theme colours')],
        'zoom' => ['route' => 'manage.settings.zoom.edit', 'icon' => 'video', 'label' => __('Zoom'), 'hint' => __('Zoom keys, how teachers use Zoom')],
        'billing' => ['route' => 'manage.billing', 'icon' => 'receipt', 'label' => __('Plan & billing'), 'hint' => __('Your plan, bills, how to pay')],
    ];
@endphp
<nav class="mx-auto mb-6 max-w-3xl" aria-label="{{ __('Settings sections') }}">
    <div class="grid grid-cols-4 gap-2">
        @foreach ($tabs as $key => $tab)
            <a href="{{ route($tab['route']) }}" @if ($active === $key) aria-current="page" @endif
               @class(['flex min-w-0 items-center gap-3 rounded-2xl px-4 py-3 ring-1 transition max-sm:flex-col max-sm:gap-1.5 max-sm:px-2 max-sm:py-2.5 max-sm:text-center',
                   'bg-white ring-2 ring-accent-500 shadow-sm' => $active === $key,
                   'bg-white/60 ring-slate-200 hover:bg-white' => $active !== $key])>
                <span @class(['grid size-9 shrink-0 place-items-center rounded-xl',
                    'bg-accent-600 text-white' => $active === $key,
                    'bg-slate-100 text-slate-500' => $active !== $key])>
                    <x-ui.icon :name="$tab['icon']" class="size-5" />
                </span>
                <span class="min-w-0 max-sm:w-full">
                    <span class="block truncate text-sm font-semibold text-slate-900 max-sm:text-xs">{{ $tab['label'] }}</span>
                    <span class="block truncate text-xs text-slate-500 max-sm:hidden">{{ $tab['hint'] }}</span>
                </span>
            </a>
        @endforeach
    </div>
</nav>
