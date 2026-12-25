<x-layouts.manage :title="__('Students')">
    <form method="GET" class="mb-5 grid gap-3 sm:grid-cols-[1fr_14rem_12rem_auto]">
        <x-ui.input name="q" :value="$filters['q']" :placeholder="$showContacts ? __('Name, student ID or mobile') : __('Name or student ID')" aria-label="{{ __('Search') }}" />
        <x-ui.select name="class" :options="$offerings->pluck('title', 'id')->all()" :value="$filters['class']" :placeholder="__('All my classes')" aria-label="{{ __('Class') }}" />
        <x-ui.select name="paid" :options="['yes' => __('Paid :month', ['month' => \App\Support\Month::name($month)]), 'no' => __('Not paid :month', ['month' => \App\Support\Month::name($month)])]"
            :value="$filters['paid']" :placeholder="__('Paid or not')" aria-label="{{ __('Payment') }}" />
        <x-ui.button variant="secondary" icon="search">{{ __('Search') }}</x-ui.button>
    </form>

    <x-ui.card :padding="false">
        @forelse ($students as $student)
            <a href="{{ route('manage.students.show', $student) }}"
                class="flex items-center gap-4 border-b border-slate-100 px-5 py-3.5 transition last:border-0 hover:bg-slate-50 sm:px-6">
                <x-ui.avatar :initials="$student->user->initials()" size="sm" />
                <div class="min-w-0 flex-1">
                    <p class="flex flex-wrap items-center gap-2 truncate text-sm font-medium text-slate-900">
                        {{ $student->user->name }}
                        @if (! $student->user->isActive())
                            <x-ui.badge color="red">{{ __('Deactivated') }}</x-ui.badge>
                        @endif
                    </p>
                    <p class="truncate text-xs text-slate-500">
                        {{ $student->student_code }}
                        @if ($showContacts) · {{ \App\Support\Phone::display($student->user->phone) }} @endif
                        @if ($student->grade) · {{ $student->grade }} @endif
                        @if ($student->school) · {{ $student->school }} @endif
                    </p>
                </div>
                <div class="hidden shrink-0 text-right text-xs text-slate-500 sm:block">
                    <p>{{ trans_choice('{0} No classes|{1} 1 class|[2,*] :count classes', $student->classes_count, ['count' => $student->classes_count]) }}</p>
                    <p>{{ __('Joined :date', ['date' => $student->created_at?->timezone(config('nexora.display_timezone'))->toFormattedDateString()]) }}</p>
                </div>
                <x-ui.icon name="arrow-right" class="size-4 shrink-0 text-slate-300" />
            </a>
        @empty
            <x-ui.empty-state icon="users"
                :title="array_filter($filters) ? __('No students found') : __('No students yet')"
                :description="array_filter($filters) ? __('Try another name or filter.') : __('Students register on your site and appear here.')" />
        @endforelse
    </x-ui.card>

    @if ($students->hasPages())
        <div class="mt-5">{{ $students->links() }}</div>
    @endif
</x-layouts.manage>
