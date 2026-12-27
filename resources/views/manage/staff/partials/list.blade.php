@forelse ($people as $person)
    @php
        $active = $person->isActive();
        $waiting = $active && $person->last_login_at === null;
    @endphp
    <div class="flex flex-col gap-3 border-b border-slate-100 px-5 py-4 last:border-0 sm:flex-row sm:items-center sm:px-6 {{ $active ? '' : 'opacity-60' }}">
        <div class="flex min-w-0 flex-1 items-center gap-4">
            <x-ui.avatar :initials="$person->initials()" :src="$person->photoUrl()" />
            <div class="min-w-0">
                <p class="flex flex-wrap items-center gap-2 text-sm font-medium text-slate-900">
                    {{ $person->name }}
                    @if (! $active)
                        <x-ui.badge color="red">{{ __('Deactivated') }}</x-ui.badge>
                    @elseif ($waiting)
                        <x-ui.badge color="amber">{{ __('Link not opened yet') }}</x-ui.badge>
                    @endif
                    @if ($person->nexora_teacher_id)
                        <x-ui.badge color="slate" title="{{ $person->nexora_synced_at ? __('Updated :date', ['date' => $person->nexora_synced_at->timezone(config('nexora.display_timezone'))->format('d M Y')]) : '' }}">{{ __('From Nexora') }}</x-ui.badge>
                        @if ($person->nexora_active === false)
                            <x-ui.badge color="amber">{{ __('Inactive in Nexora') }}</x-ui.badge>
                        @endif
                    @endif
                </p>
                <p class="truncate text-xs text-slate-500">
                    {{ \App\Support\Phone::display($person->phone) }} · {{ $person->email }}
                    @if ($person->subject_line) · {{ $person->subject_line }} @endif
                </p>
                <p class="mt-1 flex flex-wrap gap-1.5">
                    @if ($person->isInstructor())
                        <x-ui.badge color="blue">{{ trans_choice('{0} No classes|{1} 1 class|[2,*] :count classes', $person->taught_offerings_count, ['count' => $person->taught_offerings_count]) }}</x-ui.badge>
                    @endif
                    @if ($person->hasPermission('lessons'))
                        <x-ui.badge>{{ $person->isInstructor() ? __('Own classes & lessons') : __('Classes & lessons') }}</x-ui.badge>
                    @endif
                    @if ($person->hasPermission('students'))
                        <x-ui.badge>{{ $person->isInstructor() ? __('Their students') : __('Students') }}</x-ui.badge>
                    @endif
                    @if ($person->hasPermission('payments'))
                        <x-ui.badge color="green">{{ __('Payments') }}</x-ui.badge>
                    @endif
                </p>
            </div>
        </div>

        <div class="flex shrink-0 flex-wrap gap-2">
            <x-ui.button :href="route('manage.staff.edit', $person)" variant="secondary" size="sm">{{ __('Edit') }}</x-ui.button>

            @if ($waiting)
                <form method="POST" action="{{ route('manage.staff.invite', $person) }}">
                    @csrf
                    <x-ui.button variant="secondary" size="sm" icon="link">{{ __('New link') }}</x-ui.button>
                </form>
            @endif

            <form method="POST" action="{{ route('manage.staff.status', $person) }}">
                @csrf
                @method('PUT')
                <input type="hidden" name="active" value="{{ $active ? 0 : 1 }}">
                <x-ui.button variant="ghost" size="sm">{{ $active ? __('Deactivate') : __('Activate') }}</x-ui.button>
            </form>
        </div>
    </div>
@empty
    <p class="px-5 py-8 text-center text-sm text-slate-500 sm:px-6">{{ $empty }}</p>
@endforelse
