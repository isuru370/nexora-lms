<x-layouts.student :title="__('My classes')">
    <div class="flex flex-wrap items-center justify-between gap-3">
        @if ($teacher)
            <div class="flex items-center gap-3">
                <x-ui.avatar :src="$teacher->photoUrl()" :initials="$teacher->initials()" />
                <div>
                    <h1 class="text-xl font-semibold tracking-tight text-slate-900">{{ $teacher->name }}</h1>
                    @if ($teacher->subject_line) <p class="text-sm text-slate-500">{{ $teacher->subject_line }}</p> @endif
                </div>
            </div>
            <a href="{{ route('student.classes') }}" class="text-sm font-medium text-accent-700 hover:underline">{{ __('All classes') }}</a>
        @else
            <h1 class="text-xl font-semibold tracking-tight text-slate-900">{{ __('My classes') }}</h1>
        @endif
    </div>

    @if ($enrolments->isEmpty())
        <x-ui.card class="mt-6">
            <x-ui.empty-state icon="book" :title="__('You have not joined a class yet')" :description="__('Pick one of the classes below and tap Join class.')" />
        </x-ui.card>
    @else
        <div class="mt-6 grid gap-5 sm:grid-cols-2 lg:grid-cols-3 2xl:grid-cols-4">
            @foreach ($enrolments as $enrolment)
                <x-offering.card :offering="$enrolment->offering">
                    <p class="mt-2 text-xs text-slate-500">{{ trans_choice('{0} No lessons yet|{1} 1 lesson|[2,*] :count lessons', $enrolment->offering->lessons_count, ['count' => $enrolment->offering->lessons_count]) }}</p>
                    @if ($enrolment->status === \App\Enums\EnrolmentStatus::Pending)
                        <x-ui.badge color="amber" class="mt-2 self-start">{{ __('Waiting for payment') }}</x-ui.badge>
                    @endif
                </x-offering.card>
            @endforeach
        </div>
    @endif

    @include('student.partials.available')
</x-layouts.student>
