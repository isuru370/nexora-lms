{{-- One announcement card. $a, $site; $full = whole message; $unread = "New" dot. --}}
@php
    $href = $a->href($site);
    $full ??= false;
    $unread ??= false;
@endphp
<article @class(['overflow-hidden rounded-2xl bg-white shadow-card ring-1', 'ring-accent-300' => $unread, 'ring-slate-200/70' => ! $unread])>
    @if ($a->imageUrl())
        <img src="{{ $a->imageUrl() }}" alt="" loading="lazy" @class(['w-full object-cover', 'max-h-96' => $full, 'aspect-[16/7]' => ! $full])>
    @endif
    <div class="p-5">
        <div class="flex items-start gap-3">
            <div class="min-w-0 flex-1">
                <div class="flex flex-wrap items-center gap-2 text-xs text-slate-500">
                    @if ($unread) <span class="inline-flex items-center gap-1 font-semibold text-accent-700"><span class="size-2 rounded-full bg-accent-600"></span>{{ __('New') }}</span> @endif
                    @if ($a->is_pinned) <span class="inline-flex items-center gap-1 font-medium text-slate-600"><x-ui.icon name="pin" class="size-3.5" />{{ __('Pinned') }}</span> @endif
                    <span>{{ $a->publish_at->timezone(config('nexora.display_timezone'))->format('d M, g:i A') }}</span>
                </div>
                <h3 class="mt-1 text-base font-semibold text-slate-900">
                    @if (! $full)
                        <a href="{{ route('student.announcements.show', $a) }}" class="hover:underline">{{ $a->title }}</a>
                    @else
                        {{ $a->title }}
                    @endif
                </h3>
            </div>
        </div>
        @if ($a->body)
            <div @class(['mt-2 text-sm leading-relaxed text-slate-700 [overflow-wrap:anywhere]', 'line-clamp-3' => ! $full])>{{ \App\Support\RichText::render($a->body) }}</div>
        @endif
        @if ($href || ! $full)
            <div class="mt-4 flex flex-wrap items-center gap-3">
                @if ($href)
                    <x-ui.button :href="$href" size="sm" icon="arrow-right" :target="$a->opensOutside() ? '_blank' : null">{{ $a->button_text ?: __('Open') }}</x-ui.button>
                @endif
                @if (! $full && ($a->body && mb_strlen($a->body) > 160))
                    <a href="{{ route('student.announcements.show', $a) }}" class="text-sm font-medium text-accent-700 hover:underline">{{ __('Read more') }}</a>
                @endif
            </div>
        @endif
    </div>
</article>
