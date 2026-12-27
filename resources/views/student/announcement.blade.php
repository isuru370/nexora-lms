<x-layouts.student :title="$a->title">
    <div class="mx-auto max-w-2xl">
        <a href="{{ route('student.announcements') }}" class="text-sm font-medium text-slate-500 hover:text-slate-800">← {{ __('All announcements') }}</a>
        <div class="mt-4">@include('student.partials.announcement', ['a' => $a, 'site' => $site, 'full' => true])</div>
    </div>
</x-layouts.student>
