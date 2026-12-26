{{--
    Students' home page slider: slides by itself every 5 s (not when the
    student prefers less motion, or the pointer is on it), dots, arrows,
    swipe on phones. One banner: no slider.
--}}
@php $count = $banners->count(); @endphp
<section class="mb-6" aria-roledescription="carousel" aria-label="{{ __('News') }}"
    x-data="{
        i: 0, n: {{ $count }}, timer: null, x0: null,
        go(k) { this.i = (k + this.n) % this.n },
        start() { if (this.n > 1 && ! window.matchMedia('(prefers-reduced-motion: reduce)').matches) { this.stop(); this.timer = setInterval(() => this.go(this.i + 1), 5000) } },
        stop() { clearInterval(this.timer) },
    }"
    x-init="start()" x-on:mouseenter="stop()" x-on:mouseleave="start()" x-on:focusin="stop()" x-on:focusout="start()">
    <div class="relative overflow-hidden rounded-3xl bg-slate-100 shadow-card ring-1 ring-slate-200/70"
        x-on:touchstart.passive="x0 = $event.touches[0].clientX; stop()"
        x-on:touchend="if (x0 !== null) { const d = $event.changedTouches[0].clientX - x0; if (Math.abs(d) > 40) go(i + (d < 0 ? 1 : -1)); x0 = null } start()">
        <div class="flex transition-transform duration-500 ease-out motion-reduce:transition-none" x-bind:style="'transform: translateX(-' + (i * 100) + '%)'">
            @foreach ($banners as $n => $banner)
                @php
                    $href = $banner->href($site);
                    $outside = $banner->opensOutside();
                    $whole = $href && ! $banner->button_text;
                @endphp
                <div class="relative w-full shrink-0" role="group" aria-roledescription="slide" aria-label="{{ $n + 1 }} / {{ $count }}" x-bind:aria-hidden="i !== {{ $n }}">
                    @if ($whole)
                        <a href="{{ $href }}" @if ($outside) target="_blank" rel="noopener" @endif x-bind:tabindex="i === {{ $n }} ? 0 : -1" class="block">
                            <img src="{{ $banner->imageUrl() }}" alt="{{ $site->display_name }}" class="aspect-[16/5] w-full object-cover" @if ($n > 0) loading="lazy" @endif>
                        </a>
                    @else
                        <img src="{{ $banner->imageUrl() }}" alt="{{ $site->display_name }}" class="aspect-[16/5] w-full object-cover" @if ($n > 0) loading="lazy" @endif>
                        @if ($href)
                            <a href="{{ $href }}" @if ($outside) target="_blank" rel="noopener" @endif x-bind:tabindex="i === {{ $n }} ? 0 : -1"
                               class="absolute bottom-2 right-2 inline-flex h-8 items-center gap-1 rounded-lg bg-white px-3 text-xs font-semibold text-accent-700 shadow-float ring-1 ring-black/5 transition hover:bg-accent-50 sm:bottom-5 sm:right-5 sm:h-11 sm:gap-1.5 sm:rounded-xl sm:px-5 sm:text-base">
                                {{ $banner->button_text }} <x-ui.icon name="arrow-right" class="size-4" />
                            </a>
                        @endif
                    @endif
                </div>
            @endforeach
        </div>

        @if ($count > 1)
            <button type="button" x-on:click="go(i - 1)" class="absolute left-3 top-1/2 hidden size-10 -translate-y-1/2 place-items-center rounded-full bg-white/80 text-slate-700 shadow ring-1 ring-black/5 backdrop-blur transition hover:bg-white sm:grid" aria-label="{{ __('Previous') }}">
                <x-ui.icon name="arrow-right" class="size-4 rotate-180" />
            </button>
            <button type="button" x-on:click="go(i + 1)" class="absolute right-3 top-1/2 hidden size-10 -translate-y-1/2 place-items-center rounded-full bg-white/80 text-slate-700 shadow ring-1 ring-black/5 backdrop-blur transition hover:bg-white sm:grid" aria-label="{{ __('Next') }}">
                <x-ui.icon name="arrow-right" class="size-4" />
            </button>
        @endif
    </div>

    @if ($count > 1)
        <div class="mt-3 flex justify-center gap-2">
            @foreach ($banners as $n => $banner)
                <button type="button" x-on:click="go({{ $n }}); start()" class="h-2 rounded-full transition-all"
                    x-bind:class="i === {{ $n }} ? 'w-6 bg-accent-600' : 'w-2 bg-slate-300 hover:bg-slate-400'"
                    aria-label="{{ __('Banner :n', ['n' => $n + 1]) }}" x-bind:aria-current="i === {{ $n }}"></button>
            @endforeach
        </div>
    @endif
</section>
