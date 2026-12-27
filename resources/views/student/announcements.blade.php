<x-layouts.student :title="__('Announcements')">
    <div class="mx-auto max-w-2xl">
        <h1 class="text-2xl font-semibold tracking-tight text-slate-900">{{ __('Announcements') }}</h1>
        <div class="mt-6 space-y-4">
            @forelse ($announcements as $a)
                @include('student.partials.announcement', ['a' => $a, 'site' => $site, 'unread' => ! in_array($a->id, $read, true)])
            @empty
                <x-ui.card><x-ui.empty-state icon="bell" :title="__('No announcements')" :description="__('News from your classes shows here.')" /></x-ui.card>
            @endforelse
        </div>
        @if ($announcements->hasPages()) <div class="mt-4">{{ $announcements->links() }}</div> @endif
    </div>
</x-layouts.student>
