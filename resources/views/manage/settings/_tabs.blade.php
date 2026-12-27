{{-- Settings sections, one page each. --}}
@php
    $tabs = [
        'profile' => ['route' => 'manage.settings', 'icon' => 'users', 'label' => __('Profile'), 'hint' => __('Name, photo, logo, WhatsApp')],
        'look' => ['route' => 'manage.settings.look', 'icon' => 'sparkles', 'label' => __('Banner & colour'), 'hint' => __('Students\' banner, theme colours')],
        'zoom' => ['route' => 'manage.settings.zoom.edit', 'icon' => 'video', 'label' => __('Zoom'), 'hint' => __('Zoom keys, how teachers use Zoom')],
        'payments' => ['route' => 'manage.settings.payments', 'icon' => 'wallet', 'label' => __('Payments'), 'hint' => __('Bank accounts students pay into')],
        'teachers' => ['route' => 'manage.settings.teachers', 'icon' => 'graduation', 'label' => __('Teachers'), 'hint' => __('What your teachers can see')],
        'billing' => ['route' => 'manage.billing', 'icon' => 'receipt', 'label' => __('Plan & billing'), 'hint' => __('Your plan, bills, how to pay')],
    ];
    if (! app(\App\Tenancy\CurrentTeacher::class)->require()->isInstitute()) {
        unset($tabs['teachers']);
    }
@endphp
<nav class="mx-auto mb-6 max-w-3xl" aria-label="{{ __('Settings sections') }}">
    <div @class(['grid gap-2', 'grid-cols-3 sm:grid-cols-6' => count($tabs) === 6, 'grid-cols-5' => count($tabs) !== 6])>
        @foreach ($tabs as $key => $tab)
            <a href="{{ route($tab['route']) }}" title="{{ $tab['hint'] }}" @if ($active === $key) aria-current="page" @endif
               @class(['flex min-w-0 flex-col items-center gap-1.5 rounded-2xl px-2 py-2.5 text-center ring-1 transition',
                   'bg-white ring-2 ring-accent-500 shadow-sm' => $active === $key,
                   'bg-white/60 ring-slate-200 hover:bg-white' => $active !== $key])>
                <span @class(['grid size-9 shrink-0 place-items-center rounded-xl',
                    'bg-accent-600 text-white' => $active === $key,
                    'bg-slate-100 text-slate-500' => $active !== $key])>
                    <x-ui.icon :name="$tab['icon']" class="size-5" />
                </span>
                <span class="w-full min-w-0">
                    <span class="block truncate text-xs font-semibold text-slate-900 sm:text-sm">{{ $tab['label'] }}</span>
                    
                </span>
            </a>
        @endforeach
    </div>
</nav>
