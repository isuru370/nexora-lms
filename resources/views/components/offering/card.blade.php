@props(['offering', 'href' => null])

<a href="{{ $href ?? route('tenant.offerings.show', $offering) }}" {{ $attributes->merge(['class' => 'group flex flex-col overflow-hidden rounded-2xl bg-white shadow-card ring-1 ring-slate-200/70 transition hover:-translate-y-0.5 hover:shadow-float']) }}>
    <div class="bg-hero relative flex aspect-[16/9] max-h-44 w-full items-end overflow-hidden p-4">
        @if ($offering->coverUrl())
            <img src="{{ $offering->coverUrl() }}" alt="" loading="lazy" class="absolute inset-0 size-full object-cover transition duration-300 group-hover:scale-[1.03]">
            <div class="pointer-events-none absolute inset-0 bg-gradient-to-t from-black/50 via-black/0 to-black/0"></div>
        @else
            <div class="bg-grid pointer-events-none absolute inset-0 [mask-image:radial-gradient(ellipse_at_top_right,black,transparent_75%)]"></div>
        @endif
        <x-ui.badge class="relative bg-white/15 text-white ring-white/25">
            <x-ui.icon :name="$offering->isClass() ? 'calendar' : 'book'" class="size-3.5" /> {{ $offering->type->label() }}
        </x-ui.badge>
    </div>
    <div class="flex flex-1 flex-col p-5">
        <h3 class="text-base font-semibold text-slate-900 group-hover:text-brand">{{ $offering->title }}</h3>
        <p class="mt-1 text-sm text-slate-500">
            {{ $offering->subject }}
            @if ($offering->grade) · {{ $offering->grade }} @endif
            @if ($offering->mediumLabel()) · {{ $offering->mediumLabel() }} @endif
        </p>
        @if ($offering->instructor)
            <p class="mt-3 flex items-center gap-2 text-sm text-slate-700">
                <x-ui.avatar :src="$offering->instructor->photoUrl()" :initials="$offering->instructor->initials()" size="sm" />
                <span class="truncate">{{ $offering->instructor->name }}</span>
            </p>
        @endif
        {{ $slot }}
        <div class="mt-auto flex items-center justify-between pt-4">
            <span class="text-sm font-semibold text-slate-900">{{ $offering->feeLabel() }}</span>
            <span class="flex items-center gap-1 text-sm font-medium text-brand">{{ __('View') }} <x-ui.icon name="arrow-right" class="size-4 transition group-hover:translate-x-0.5" /></span>
        </div>
    </div>
</a>
