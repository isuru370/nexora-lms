<x-layouts.student :title="__('Home')">
    @if ($banners->isNotEmpty())
        <x-slot:hero>
            @include('student.partials.banners', ['banners' => $banners, 'site' => $site])
        </x-slot:hero>
    @endif

    <section class="bg-hero relative overflow-hidden rounded-3xl px-6 py-8 sm:px-8 sm:py-10">
        <div class="bg-grid pointer-events-none absolute inset-0 [mask-image:radial-gradient(ellipse_at_top_right,black,transparent_70%)]"></div>
        <div class="relative">
            <p class="text-sm font-medium text-accent-100">{{ __('Hello,') }}</p>
            <h1 class="mt-1 text-2xl font-semibold tracking-tight text-white sm:text-3xl">{{ $user->name }}</h1>
            <div class="mt-4 flex flex-wrap items-center gap-2 text-sm text-ink-200">
                <x-ui.badge color="accent" class="bg-white/10 text-white ring-white/20">{{ $student?->student_code }}</x-ui.badge>
                @if ($student?->grade)
                    <span>· {{ $student->grade }}</span>
                @endif
                @if ($student?->school)
                    <span>· {{ $student->school }}</span>
                @endif
            </div>
        </div>
    </section>

    @if ($student && ($percent = $student->profilePercent()) < 100)
        <a href="{{ route('student.profile') }}" class="mt-4 flex items-center gap-4 rounded-2xl bg-white p-4 shadow-card ring-1 ring-slate-200/70 transition hover:shadow-float">
            <span class="grid size-11 shrink-0 place-items-center rounded-xl bg-accent-50 text-accent-700 ring-1 ring-accent-100"><x-ui.icon name="users" class="size-5" /></span>
            <span class="min-w-0 flex-1">
                <span class="block text-sm font-semibold text-slate-900">{{ __('Complete your profile') }} · {{ $percent }}%</span>
                <span class="block text-xs text-slate-500">{{ __('Add your photo, school, address and a parent\'s number.') }}</span>
                <span class="mt-2 block h-1.5 max-w-xs overflow-hidden rounded-full bg-slate-100"><span class="block h-full rounded-full bg-accent-600" style="width: {{ $percent }}%"></span></span>
            </span>
            <x-ui.icon name="arrow-right" class="size-4 shrink-0 text-slate-400" />
        </a>
    @endif

    @if ($admission)
        <div @class(['mt-4 flex flex-wrap items-center gap-4 rounded-2xl p-4 ring-1', 'bg-amber-50 ring-amber-200' => $admission['state'] === 'waiting', 'bg-accent-50 ring-accent-200' => $admission['state'] === 'due'])>
            <span class="grid size-11 shrink-0 place-items-center rounded-xl bg-white text-accent-700 ring-1 ring-accent-100"><x-ui.icon name="wallet" class="size-5" /></span>
            <div class="min-w-0 flex-1">
                <p class="text-sm font-semibold text-slate-900">{{ __('Admission fee · :fee', ['fee' => \App\Support\Money::lkr($admission['fee'])]) }}</p>
                <p class="text-xs text-slate-600">{{ $admission['state'] === 'waiting' ? __('Your slip is being checked.') : ($site->admission_note ?: __('Once only. It is added to your first payment.')) }}</p>
            </div>
            @if ($admission['state'] === 'due')
                <x-ui.button :href="route('student.pay')" size="sm" icon="wallet">{{ __('Pay') }}</x-ui.button>
            @endif
        </div>
    @endif

    @if ($news->isNotEmpty())
        <section class="mt-6">
            <div class="flex items-center justify-between">
                <h2 class="text-base font-semibold text-slate-900">{{ __('Announcements') }}</h2>
                <a href="{{ route('student.announcements') }}" class="text-sm font-medium text-accent-700 hover:underline">{{ __('See all') }}</a>
            </div>
            <div class="mt-3 grid gap-4 md:grid-cols-2 xl:grid-cols-3">
                @foreach ($news as $a)
                    @include('student.partials.announcement', ['a' => $a, 'site' => $site, 'unread' => ! in_array($a->id, $newsRead, true)])
                @endforeach
            </div>
        </section>
    @endif

    @if ($instructors->isNotEmpty())
        <section class="mt-6">
            <h2 class="text-base font-semibold text-slate-900">{{ __('Our teachers') }}</h2>
            {{-- One row that scrolls sideways on small screens. --}}
            <div class="-mx-4 mt-3 flex snap-x gap-3 overflow-x-auto px-4 pb-2 sm:-mx-0 sm:px-0">
                @foreach ($instructors as $instructor)
                    <a href="{{ $instructor->profileUrl() ?? route('student.classes', ['teacher' => $instructor->id]) }}"
                        class="flex w-40 shrink-0 snap-start flex-col items-center rounded-2xl bg-white p-4 text-center shadow-card ring-1 ring-slate-200/70 transition hover:-translate-y-0.5 hover:shadow-float">
                        <x-ui.avatar :src="$instructor->photoUrl()" :initials="$instructor->initials()" size="lg" />
                        <span class="mt-3 line-clamp-2 text-sm font-semibold text-slate-900">{{ $instructor->name }}</span>
                        @if ($instructor->subject_line)
                            <span class="mt-0.5 line-clamp-2 text-xs text-slate-500">{{ $instructor->subject_line }}</span>
                        @endif
                    </a>
                @endforeach
            </div>
        </section>
    @endif

    <div class="mt-6 grid gap-4 sm:grid-cols-2">
        <x-ui.card :title="__('Next live class')" :padding="$live->isEmpty()">
            @forelse ($live as $item)
                @include('student.partials.live-row', ['item' => $item])
            @empty
                <x-ui.empty-state class="!py-6" icon="video" :title="__('No live classes yet')" :description="__('When your teacher schedules a class, it shows here with a Join button.')" />
            @endforelse
            @if ($live->isNotEmpty())
                <x-slot:actions>
                    <a href="{{ route('student.live') }}" class="text-sm font-medium text-accent-700 hover:underline">{{ __('See all') }}</a>
                </x-slot:actions>
            @endif
        </x-ui.card>

        <x-ui.card :title="__('Continue watching')" :padding="$recent->isEmpty()">
            @forelse ($recent as $view)
                <a href="{{ route('tenant.lessons.show', $view->lesson) }}" class="flex items-center gap-3 border-b border-slate-100 px-5 py-3 last:border-0 hover:bg-slate-50 sm:px-6">
                    <span class="grid size-9 shrink-0 place-items-center rounded-full bg-brand text-white"><x-ui.icon name="play" class="size-4" /></span>
                    <span class="min-w-0">
                        <span class="block truncate text-sm font-medium text-slate-900">{{ $view->lesson->title }}</span>
                        <span class="block truncate text-xs text-slate-500">{{ $view->lesson->offering?->title }}</span>
                    </span>
                </a>
            @empty
                <x-ui.empty-state class="!py-6" icon="play" :title="__('No lessons watched yet')" :description="__('Lessons you open will show up here.')" />
            @endforelse
        </x-ui.card>
    </div>

    <div class="mt-8 flex items-center justify-between">
        <h2 class="text-lg font-semibold text-slate-900">{{ __('My classes') }}</h2>
        @if ($enrolments->isNotEmpty())
            <a href="{{ route('student.classes') }}" class="text-sm font-medium text-brand hover:underline">{{ __('See all') }}</a>
        @endif
    </div>

    @if ($enrolments->isEmpty())
        <x-ui.card class="mt-4">
            <x-ui.empty-state icon="book" :title="__('You have not joined a class yet')" :description="__('Pick one of the classes below and tap Join class.')" />
        </x-ui.card>
    @else
        <div class="mt-4 grid gap-5 sm:grid-cols-2 lg:grid-cols-3 2xl:grid-cols-4">
            @foreach ($enrolments as $enrolment)
                <x-offering.card :offering="$enrolment->offering" />
            @endforeach
        </div>
    @endif

    @include('student.partials.available')
</x-layouts.student>
