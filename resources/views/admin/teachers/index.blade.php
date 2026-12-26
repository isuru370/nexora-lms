<x-layouts.admin :title="__('Teachers')">
    <x-slot:actions>
        <x-ui.button :href="route('admin.teachers.create')" icon="plus" size="sm">{{ __('New site') }}</x-ui.button>
    </x-slot:actions>

    @error('invite')
        <div class="mb-5 flex items-center gap-2 rounded-2xl bg-red-50 px-4 py-3 text-sm text-red-700 ring-1 ring-red-200">
            <x-ui.icon name="alert" class="size-5 shrink-0" /> {{ $message }}
        </div>
    @enderror

    <form method="GET" class="mb-5 flex flex-wrap items-center gap-3">
        <x-ui.input name="q" :value="$search" :placeholder="__('Search by name, site or phone')" :prefix="null" aria-label="{{ __('Search') }}" class="w-full max-w-md" />
        <div class="flex flex-wrap gap-1.5">
            @foreach (['' => __('All'), 'ending' => __('Ending in 7 days'), 'trial' => __('Trial'), 'active' => __('Active'), 'grace' => __('Grace'), 'locked' => __('Locked')] as $value => $label)
                <a href="{{ route('admin.teachers.index', array_filter(['q' => $search, 'status' => $value])) }}"
                   @class(['rounded-full px-3 py-1.5 text-xs font-medium ring-1 transition',
                       'bg-ink-900 text-white ring-ink-900' => $status === $value,
                       'bg-white text-slate-600 ring-slate-200 hover:bg-slate-50' => $status !== $value])>{{ $label }}</a>
            @endforeach
        </div>
    </form>

    <x-ui.card :padding="false">
        @if ($teachers->isEmpty())
            <x-ui.empty-state icon="users" :title="$search ? __('No teachers found') : __('No teachers yet')" :description="$search ? __('Try another name or phone number.') : __('Create the first teacher site to get started.')">
                @unless ($search)
                    <x-ui.button :href="route('admin.teachers.create')" icon="plus">{{ __('New site') }}</x-ui.button>
                @endunless
            </x-ui.empty-state>
        @else
            <div class="relative overflow-x-auto">
                <table class="min-w-full text-sm">
                    <thead>
                        <tr class="border-b border-slate-100 text-left text-xs font-semibold uppercase tracking-wide text-slate-500">
                            <th class="px-6 py-3">{{ __('Teacher / institute') }}</th>
                            <th class="px-6 py-3">{{ __('Site') }}</th>
                            <th class="px-6 py-3">{{ __('Phone') }}</th>
                            <th class="px-6 py-3">{{ __('Status') }}</th>
                            <th class="px-6 py-3 text-right">{{ __('Students') }}</th>
                            <th class="px-6 py-3">{{ __('Until') }}</th>
                            <th class="px-6 py-3"><span class="sr-only">{{ __('Actions') }}</span></th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @foreach ($teachers as $teacher)
                            <tr class="hover:bg-slate-50/60">
                                <td class="px-6 py-3.5">
                                    <div class="flex items-center gap-3">
                                        <x-ui.avatar :src="$teacher->photoUrl()" :initials="$teacher->initials()" :color="$teacher->brandColor()" size="sm" />
                                        <div>
                                            <p class="flex items-center gap-2 font-medium text-slate-900">
                                                <a href="{{ route('admin.teachers.show', $teacher) }}" class="hover:text-accent-700 hover:underline">{{ $teacher->display_name }}</a>
                                                @if ($teacher->isInstitute())
                                                    <x-ui.badge color="blue">{{ __('Institute') }}</x-ui.badge>
                                                @endif
                                            </p>
                                            <p class="text-xs text-slate-500">{{ $teacher->subject_line }}</p>
                                        </div>
                                    </div>
                                </td>
                                <td class="px-6 py-3.5">
                                    <a href="{{ $teacher->url() }}" target="_blank" class="inline-flex items-center gap-1 text-ink-700 hover:underline">
                                        {{ $teacher->slug }} <x-ui.icon name="external" class="size-3.5" />
                                    </a>
                                </td>
                                <td class="px-6 py-3.5 text-slate-600 tabular-nums">{{ \App\Support\Phone::display($teacher->phone) }}</td>
                                <td class="px-6 py-3.5"><x-ui.badge :color="$teacher->status->color()">{{ $teacher->isBlocked() ? __('Blocked') : $teacher->status->label() }}</x-ui.badge></td>
                                <td class="px-6 py-3.5 text-right tabular-nums text-slate-700">{{ number_format($teacher->students_count) }}</td>
                                <td class="px-6 py-3.5 text-slate-600">{{ (match ($teacher->status) { \App\Enums\TeacherStatus::Trial => $teacher->trial_ends_on, \App\Enums\TeacherStatus::Active => $teacher->paid_until, \App\Enums\TeacherStatus::Grace => $teacher->grace_ends_on, default => null })?->format('d M Y') ?? '—' }}</td>
                                <td class="px-6 py-3.5 text-right">
                                    <div class="flex items-center justify-end gap-1">
                                        <form method="POST" action="{{ route('admin.teachers.powered-by', $teacher) }}">
                                            @csrf @method('PUT')
                                            <input type="hidden" name="show" value="{{ $teacher->showsPoweredBy() ? 0 : 1 }}">
                                            <x-ui.button variant="ghost" size="sm" :title="__('Show or hide “Powered by NexoraLMS” on this site')">
                                                {{ $teacher->showsPoweredBy() ? __('Powered by: shown') : __('Powered by: hidden') }}
                                            </x-ui.button>
                                        </form>
                                        <form method="POST" action="{{ route('admin.teachers.invite', $teacher) }}">
                                            @csrf
                                            <x-ui.button variant="ghost" size="sm" icon="link" title="{{ __('Email a new set-password link to the teacher') }}">{{ __('Resend invite') }}</x-ui.button>
                                        </form>
                                    </div>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            @if ($teachers->hasPages())
                <div class="border-t border-slate-100 px-6 py-4">{{ $teachers->links() }}</div>
            @endif
        @endif
    </x-ui.card>
</x-layouts.admin>
