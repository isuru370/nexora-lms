<x-layouts.student :title="$instructor->name">
    {{-- Banner: edge to edge; without one, the site's colours. --}}
    <x-slot:hero>
        <section class="relative">
            @if ($instructor->coverUrl())
                <img src="{{ $instructor->coverUrl() }}" alt="" class="aspect-[16/5] max-h-[28rem] w-full object-cover">
            @else
                <div class="bg-hero relative aspect-[16/5] max-h-72 w-full overflow-hidden sm:max-h-80">
                    <div class="bg-grid pointer-events-none absolute inset-0 [mask-image:radial-gradient(ellipse_at_top_right,black,transparent_70%)]"></div>
                </div>
            @endif
        </section>
    </x-slot:hero>

    {{-- Who --}}
    <section class="relative rounded-3xl bg-white p-6 shadow-card ring-1 ring-slate-200/70 sm:-mt-20 sm:p-8">
        <div class="flex flex-col gap-5 sm:flex-row sm:items-end">
            <x-ui.avatar :src="$instructor->photoUrl()" :initials="$instructor->initials()" size="xl" class="shadow-float ring-4 ring-white sm:-mt-20" />
            <div class="min-w-0 flex-1">
                <h1 class="text-2xl font-semibold tracking-tight text-slate-900 sm:text-3xl">{{ $instructor->name }}</h1>
                @if ($instructor->subject_line)
                    <p class="mt-1 text-base text-slate-600">{{ $instructor->subject_line }}</p>
                @endif
                @if ($instructor->qualifications)
                    <p class="mt-2 flex items-start gap-2 text-sm text-slate-500"><x-ui.icon name="graduation" class="mt-0.5 size-4 shrink-0" /> {{ $instructor->qualifications }}</p>
                @endif
            </div>
            <div class="flex flex-wrap gap-2">
                @if ($instructor->youtube_url)
                    <x-ui.button :href="$instructor->youtube_url" target="_blank" rel="noopener" variant="secondary" size="sm" icon="play">YouTube</x-ui.button>
                @endif
                @if ($instructor->facebook_url)
                    <x-ui.button :href="$instructor->facebook_url" target="_blank" rel="noopener" variant="secondary" size="sm" icon="external">Facebook</x-ui.button>
                @endif
                @if ($offerings->isNotEmpty())
                    <x-ui.button href="#classes" size="sm" icon="arrow-right">{{ __('See classes') }}</x-ui.button>
                @endif
            </div>
        </div>

        @if ($instructor->about || $instructor->bio)
            <div class="mt-6 border-t border-slate-100 pt-6">
                <h2 class="text-sm font-semibold uppercase tracking-wide text-slate-500">{{ __('About') }}</h2>
                <div class="mt-2 max-w-3xl whitespace-pre-line text-[15px] leading-relaxed text-slate-700">{{ $instructor->about ?: $instructor->bio }}</div>
            </div>
        @endif
    </section>

    {{-- Next live classes --}}
    @if ($nextLive->isNotEmpty())
        <section class="mt-8">
            <h2 class="text-lg font-semibold text-slate-900">{{ __('Next live classes') }}</h2>
            <div class="mt-3 grid gap-3 sm:grid-cols-3">
                @foreach ($nextLive as $s)
                    <div class="flex items-center gap-4 rounded-2xl bg-white p-4 shadow-card ring-1 ring-slate-200/70">
                        <div class="grid w-14 shrink-0 place-items-center rounded-xl bg-accent-50 py-1.5 text-center ring-1 ring-accent-100">
                            <span class="text-[11px] font-semibold uppercase text-accent-700">{{ $s->local()->format('M') }}</span>
                            <span class="text-lg font-semibold leading-tight text-slate-900">{{ $s->local()->format('j') }}</span>
                        </div>
                        <div class="min-w-0">
                            <p class="truncate text-sm font-semibold text-slate-900">{{ $s->offering->title }}</p>
                            <p class="text-xs text-slate-500">{{ $s->local()->format('l') }} · {{ $s->local()->format('g.i A') }}</p>
                        </div>
                    </div>
                @endforeach
            </div>
        </section>
    @endif

    {{-- Classes --}}
    <section id="classes" class="mt-8 scroll-mt-24">
        <h2 class="text-lg font-semibold text-slate-900">{{ __('Classes') }}</h2>
        @if ($offerings->isEmpty())
            <p class="mt-3 rounded-2xl bg-white p-6 text-center text-sm text-slate-500 shadow-card ring-1 ring-slate-200/70">{{ __('No classes open yet. Check back soon.') }}</p>
        @else
            <div class="mt-3 grid gap-4 sm:grid-cols-2 lg:grid-cols-3 2xl:grid-cols-4">
                @foreach ($offerings as $offering)
                    <x-offering.card :offering="$offering" />
                @endforeach
            </div>
        @endif
    </section>

    {{-- Free videos --}}
    @if ($freeVideos->isNotEmpty())
        <section class="mt-8">
            <h2 class="text-lg font-semibold text-slate-900">{{ __('Free videos') }}</h2>
            <p class="text-sm text-slate-500">{{ __('Watch these for free, no payment needed.') }}</p>
            <div class="mt-3 grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                @foreach ($freeVideos as $lesson)
                    <a href="{{ route('tenant.lessons.show', $lesson) }}" class="group overflow-hidden rounded-2xl bg-white shadow-card ring-1 ring-slate-200/70 transition hover:-translate-y-0.5 hover:shadow-float">
                        <div class="relative aspect-video bg-slate-100">
                            <img src="{{ $lesson->thumbnailUrl() }}" alt="" loading="lazy" class="size-full object-cover">
                            <span class="absolute inset-0 grid place-items-center bg-black/0 transition group-hover:bg-black/20">
                                <span class="grid size-12 place-items-center rounded-full bg-white/90 text-accent-700 shadow"><x-ui.icon name="play" class="size-5" /></span>
                            </span>
                            <x-ui.badge color="green" class="absolute left-2 top-2">{{ __('Free') }}</x-ui.badge>
                        </div>
                        <div class="p-3">
                            <p class="line-clamp-2 text-sm font-medium text-slate-900">{{ $lesson->title }}</p>
                            <p class="mt-0.5 truncate text-xs text-slate-500">{{ $lesson->offering->title }}</p>
                        </div>
                    </a>
                @endforeach
            </div>
        </section>
    @endif
</x-layouts.student>
