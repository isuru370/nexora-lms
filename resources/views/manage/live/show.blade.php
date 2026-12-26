@php
    use App\Models\LiveSession;

    $status = $session->status();
    $over = in_array($status, [LiveSession::COMPLETED, LiveSession::CANCELLED], true) && ! $session->cancelled_at;
    $students = $audience['students'];
    $ticked = $audience['ticked'];
    $paidIds = $students->filter(fn ($e) => app(\App\Services\Access\AccessService::class)->covers($e, $offering, $session->month()))->pluck('student_id')->map(fn ($id) => (int) $id)->values();
@endphp

<x-layouts.manage :title="$session->displayTitle()" :subtitle="$offering->title">
    <x-slot:actions>
        <x-ui.button :href="route('manage.live.class', $offering)" variant="secondary" size="sm" icon="calendar">{{ __('All days') }}</x-ui.button>
        <x-ui.button :href="route('manage.live.day.edit', $session)" variant="secondary" size="sm" icon="settings">{{ __('Edit') }}</x-ui.button>
    </x-slot:actions>

    <div class="grid gap-6 lg:grid-cols-[22rem_1fr]">
        <div class="space-y-6">
            <x-ui.card>
                <div class="flex items-start justify-between gap-3">
                    <div>
                        <p class="text-sm text-slate-500">{{ $session->local()->format('l') }}</p>
                        <p class="text-lg font-semibold text-slate-900">{{ $session->local()->format('j F Y') }}</p>
                        <p class="text-sm text-slate-600">{{ $session->local()->format('g.i A') }} – {{ $session->local('ends_at')->format('g.i A') }}</p>
                    </div>
                    @include('manage.live._status', ['session' => $session])
                </div>

                <dl class="mt-5 space-y-3 text-sm">
                    <div class="flex justify-between gap-4"><dt class="text-slate-500">{{ __('Joined') }}</dt><dd class="font-medium text-slate-900">{{ $session->attendances_count }}</dd></div>
                    <div class="flex justify-between gap-4"><dt class="text-slate-500">{{ __('Zoom') }}</dt>
                        <dd class="truncate text-right font-medium text-slate-900">
                            @if ($session->zoom_join_url)
                                <a href="{{ $session->zoom_join_url }}" target="_blank" rel="noopener" class="text-accent-700 hover:underline">{{ __('Open as host') }}</a>
                                @if ($session->zoom_meeting_id) <span class="block text-xs text-slate-500">{{ __('ID') }} {{ $session->zoom_meeting_id }} @if ($session->zoom_passcode) · {{ __('Passcode') }} {{ $session->zoom_passcode }} @endif</span> @endif
                            @else
                                <span class="text-amber-700">{{ __('No link yet') }}</span>
                            @endif
                        </dd>
                    </div>
                    @if ($zoomReady && ! $session->cancelled_at && $session->ends_at->isFuture())
                        <div class="rounded-xl bg-slate-50 p-3 ring-1 ring-slate-200/70">
                            @if ($session->zoom_sync === 'failed')
                                <p class="text-xs text-red-700">{{ __('Zoom did not work: :error', ['error' => $session->zoom_error]) }}</p>
                            @elseif ($session->zoom_managed)
                                <p class="text-xs text-slate-600">{{ __('Zoom meeting made by NexoraLMS. It follows changes to this day.') }}</p>
                            @elseif (! $session->zoom_join_url)
                                <p class="text-xs text-slate-600">{{ __('The Zoom meeting is made :days days before the class.', ['days' => config('nexora.zoom.days_ahead')]) }}</p>
                            @endif
                            @if ($session->zoom_sync === 'failed' || ! $session->zoom_join_url)
                                <form method="POST" action="{{ route('manage.live.zoom', $session) }}" class="mt-2">
                                    @csrf
                                    <x-ui.button variant="secondary" size="sm" icon="video">{{ $session->zoom_sync === 'failed' ? __('Try again') : __('Create Zoom now') }}</x-ui.button>
                                </form>
                            @endif
                        </div>
                    @endif
                    @if ($session->cancelled_at && $session->cancel_reason)
                        <div class="flex justify-between gap-4"><dt class="text-slate-500">{{ __('Reason') }}</dt><dd class="text-right text-slate-900">{{ $session->cancel_reason }}</dd></div>
                    @endif
                </dl>

                <div class="mt-5 border-t border-slate-100 pt-4">
                    @if ($session->cancelled_at)
                        <form method="POST" action="{{ route('manage.live.cancel', $session) }}">
                            @csrf @method('PUT')
                            <input type="hidden" name="restore" value="1">
                            <x-ui.button variant="secondary" size="sm" block>{{ __('Put this day back on') }}</x-ui.button>
                        </form>
                    @elseif (! $over)
                        <form method="POST" action="{{ route('manage.live.cancel', $session) }}" x-data="{ open: false }" class="space-y-2">
                            @csrf @method('PUT')
                            <x-ui.button type="button" variant="ghost" size="sm" x-show="! open" x-on:click="open = true">{{ __('Cancel this day') }}</x-ui.button>
                            <div x-cloak x-show="open" class="space-y-2">
                                <x-ui.input name="reason" :label="__('Reason (students see it)')" :placeholder="__('e.g. Teacher is ill')" />
                                <x-ui.button variant="danger" size="sm" block>{{ __('Cancel this day') }}</x-ui.button>
                            </div>
                        </form>
                    @endif
                </div>
            </x-ui.card>

            <x-ui.card :title="__('Attendance')" :description="__('Students who pressed Join.')" :padding="false">
                @forelse ($session->attendances as $attendance)
                    <div class="flex items-center gap-3 border-b border-slate-100 px-5 py-3 last:border-0 sm:px-6">
                        <x-ui.avatar :initials="$attendance->student->user->initials()" size="sm" />
                        <div class="min-w-0 flex-1">
                            <p class="truncate text-sm font-medium text-slate-900">{{ $attendance->student->user->name }}</p>
                            <p class="text-xs text-slate-500">{{ $attendance->student->student_code }} · {{ $attendance->first_joined_at->setTimezone(config('nexora.display_timezone'))->format('g.i A') }}
                                @if ($attendance->joins > 1) · {{ __(':count times', ['count' => $attendance->joins]) }} @endif</p>
                        </div>
                    </div>
                @empty
                    <p class="px-5 py-6 text-center text-sm text-slate-500 sm:px-6">{{ __('Nobody has joined yet.') }}</p>
                @endforelse
            </x-ui.card>
        </div>

        <x-ui.card :title="$session->recording ? __('Recording') : __('Add the recording')"
            :description="__('Upload the class to YouTube as Unlisted, paste the link, and tick who can watch it. You can change both later.')">
            @if ($session->cancelled_at)
                <p class="text-sm text-slate-500">{{ __('This day was cancelled.') }}</p>
            @else
                <form method="POST" action="{{ route('manage.live.recording', $session) }}" class="space-y-5"
                    x-data="{ ticked: @js($ticked), paid: @js($paidIds), all: @js($students->pluck('student_id')->map(fn ($id) => (int) $id)->values()) }">
                    @csrf @method('PUT')
                    <div class="grid gap-5 sm:grid-cols-2">
                        <x-ui.input name="video" :label="__('YouTube link')" :value="$session->recording ? 'https://youtu.be/'.$session->recording->video_ref : null" placeholder="https://youtu.be/..." required />
                        <x-ui.input name="title" :label="__('Title')" :value="$session->recording?->title" :placeholder="$session->displayTitle().' – '.$session->local()->format('j M Y')" />
                    </div>

                    <div>
                        <div class="flex flex-wrap items-center justify-between gap-2">
                            <p class="text-sm font-medium text-slate-700">{{ __('Who can watch') }} · <span x-text="ticked.length"></span> / {{ $students->count() }}</p>
                            <div class="flex flex-wrap gap-2">
                                <x-ui.button type="button" variant="secondary" size="sm" x-on:click="ticked = [...paid]">{{ __('Paid for :month', ['month' => \App\Support\Month::name($session->month())]) }}</x-ui.button>
                                <x-ui.button type="button" variant="secondary" size="sm" x-on:click="ticked = [...all]">{{ __('Select all') }}</x-ui.button>
                                <x-ui.button type="button" variant="ghost" size="sm" x-on:click="ticked = []">{{ __('Clear') }}</x-ui.button>
                            </div>
                        </div>

                        <div class="mt-3 max-h-[28rem] divide-y divide-slate-100 overflow-y-auto rounded-xl ring-1 ring-slate-200">
                            @forelse ($students as $enrolment)
                                @php $id = (int) $enrolment->student_id; @endphp
                                <label class="flex cursor-pointer items-center gap-3 px-4 py-2.5 hover:bg-slate-50">
                                    <input type="checkbox" name="students[]" value="{{ $id }}" x-model.number="ticked" class="size-4 rounded border-slate-300 text-accent-600 focus:ring-accent-500">
                                    <span class="min-w-0 flex-1 truncate text-sm text-slate-900">{{ $enrolment->student->user->name }}</span>
                                    <span class="text-xs text-slate-500">{{ $enrolment->student->student_code }}</span>
                                    @if ($paidIds->contains($id))
                                        <x-ui.badge color="green">{{ __('Paid') }}</x-ui.badge>
                                    @else
                                        <x-ui.badge color="red">{{ __('Not paid') }}</x-ui.badge>
                                    @endif
                                </label>
                            @empty
                                <p class="px-4 py-6 text-center text-sm text-slate-500">{{ __('No students in this class yet.') }}</p>
                            @endforelse
                        </div>
                    </div>

                    <x-ui.button icon="check">{{ $session->recording ? __('Save changes') : __('Save recording') }}</x-ui.button>
                </form>
            @endif
        </x-ui.card>
    </div>
</x-layouts.manage>
