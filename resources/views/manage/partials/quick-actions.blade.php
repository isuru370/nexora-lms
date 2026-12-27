{{-- Shortcuts, only for what this person may do. --}}
@php
    $u = auth()->user();
    $actions = array_filter([
        $u->hasPermission('lessons') ? ['plus', __('New class'), route('manage.classes.create')] : null,
        ! $u->isInstructor() && $u->hasPermission('payments') && $u->hasPermission('students') ? ['receipt', __('Take a payment'), route('manage.students.index')] : null,
        ! $u->isInstructor() && $u->hasPermission('payments') ? ['wallet', __('Other income'), route('manage.income.create')] : null,
        $u->hasPermission('announcements') ? ['megaphone', __('New announcement'), route('manage.announcements.create')] : null,
        ! $u->isInstructor() && $u->hasPermission('reports') ? ['card', __('Add an expense'), route('manage.expenses.index')] : null,
        $u->hasPermission('lessons') ? ['video', __('Live classes'), route('manage.live.index')] : null,
    ]);
@endphp
<div class="grid grid-cols-2 gap-2 sm:grid-cols-3 lg:grid-cols-6">
    @foreach ($actions as [$icon, $label, $href])
        <a href="{{ $href }}" class="flex flex-col items-center gap-2 rounded-2xl px-3 py-4 text-center ring-1 ring-slate-200 transition hover:bg-slate-50 hover:ring-accent-300">
            <span class="grid size-10 place-items-center rounded-xl bg-accent-50 text-accent-700"><x-ui.icon :name="$icon" class="size-5" /></span>
            <span class="text-xs font-semibold text-slate-800">{{ $label }}</span>
        </a>
    @endforeach
</div>
