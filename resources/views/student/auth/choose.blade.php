<x-layouts.auth
    :teacher="$currentTeacher"
    :title="$title"
    :subtitle="__('More than one student uses this number. Pick your name.')"
    :panel-title="__('Brothers and sisters, one number.')"
    :panel-text="__('Each student has their own account, classes and payments.')"
>
    <form method="POST" action="{{ $action }}" class="space-y-3">
        @csrf
        @foreach ($accounts as $account)
            <button name="account" value="{{ $account->id }}"
                class="flex w-full items-center gap-4 rounded-2xl bg-white p-4 text-left shadow-card ring-1 ring-slate-200/70 transition hover:ring-ink-300">
                <x-ui.avatar :initials="$account->initials()" />
                <span class="min-w-0">
                    <span class="block truncate font-semibold text-slate-900">{{ $account->name }}</span>
                    <span class="block truncate text-sm text-slate-500">{{ $account->student?->student_code }} @if ($account->student?->grade) · {{ $account->student->grade }} @endif</span>
                </span>
            </button>
        @endforeach
    </form>
</x-layouts.auth>
