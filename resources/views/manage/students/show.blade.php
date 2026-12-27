@php
    use App\Models\AccessOverride;
    use App\Services\Students\MonthStatus;
    use App\Support\Month;

    $user = $student->user;
    $badge = [
        MonthStatus::PAID => ['green', __('Paid')],
        MonthStatus::MARKED => ['green', __('Paid (marked)')],
        MonthStatus::FREE => ['blue', __('Free')],
        MonthStatus::GRANT => ['amber', __('Temporary access')],
        MonthStatus::GRACE => ['amber', __('Grace days')],
        MonthStatus::UNPAID => ['red', __('Not paid')],
        MonthStatus::FREE_CARD => ['blue', __('Free card')],
    ];
    $today = Month::today()->toDateString();
    // Months a free month can be given for: 6 back, this month and next.
    $freeMonths = [Month::next(Month::current()) => Month::label(Month::next(Month::current()))];
    for ($m = Month::current(), $i = 0; $i <= 6; $i++, $m = Month::previous($m)) {
        $freeMonths[$m] = Month::label($m);
    }
@endphp

<x-layouts.manage :title="$user->name" :subtitle="$student->student_code">
    <x-slot:actions>
        @if (auth()->user()->hasPermission('announcements'))
            <x-ui.button :href="route('manage.announcements.create', ['student' => $student->id])" variant="secondary" size="sm" icon="megaphone">{{ __('Send a message') }}</x-ui.button>
        @endif
        @if ($canMoney)
            <x-ui.button :href="route('manage.payments.office', $student)" size="sm" icon="receipt">{{ __('Take a payment') }}</x-ui.button>
        @endif
    </x-slot:actions>
    <div class="grid gap-6 lg:grid-cols-[22rem_1fr]">
        {{-- Left: details --}}
        <div class="space-y-6">
            <x-ui.card>
                <div class="flex items-center gap-4">
                    <x-ui.avatar :src="$user->photoUrl()" :initials="$user->initials()" size="lg" />
                    <div class="min-w-0">
                        <p class="truncate text-lg font-semibold text-slate-900">{{ $user->name }}</p>
                        <p class="text-sm text-slate-500">{{ $student->student_code }}</p>
                        @if (! $user->isActive())
                            <x-ui.badge color="red" class="mt-1">{{ __('Deactivated') }}</x-ui.badge>
                        @endif
                    </div>
                </div>

                <dl class="mt-5 space-y-3 text-sm">
                    @if ($showContacts)
                        <div class="flex justify-between gap-4">
                            <dt class="text-slate-500">{{ __('Mobile') }}</dt>
                            <dd class="text-right font-medium text-slate-900">
                                {{ \App\Support\Phone::display($user->phone) }}
                                @if ($user->phone_verified_at) <x-ui.icon name="check-circle" class="inline size-4 text-emerald-600" /> @endif
                            </dd>
                        </div>
                        <div class="flex justify-between gap-4">
                            <dt class="text-slate-500">{{ __('Email') }}</dt>
                            <dd class="truncate text-right font-medium text-slate-900">
                                {{ $user->email ?: '—' }}
                                @if ($user->email && $user->email_verified_at) <x-ui.icon name="check-circle" class="inline size-4 text-emerald-600" /> @endif
                            </dd>
                        </div>
                    @endif
                    @if ($showContacts)
                        @foreach ([
                            __('WhatsApp') => \App\Support\Phone::display($student->whatsapp),
                            __('Date of birth') => $student->date_of_birth?->format('d M Y'),
                            __('NIC') => $student->nic,
                            __('Address') => $student->address,
                            __('District') => $student->district,
                            __('Guardian') => trim(($student->guardian_name ?? '').($student->guardian_relation ? ' ('.(\App\Support\StudentProfile::relationLabels()[$student->guardian_relation] ?? '').')' : '')),
                            __('Guardian phone') => \App\Support\Phone::display($student->guardian_phone),
                        ] as $label => $value)
                            <div class="flex justify-between gap-4"><dt class="shrink-0 text-slate-500">{{ $label }}</dt><dd class="text-right font-medium text-slate-900">{{ filled($value) ? $value : '—' }}</dd></div>
                        @endforeach
                    @endif
                    <div class="flex justify-between gap-4"><dt class="text-slate-500">{{ __('School') }}</dt><dd class="text-right font-medium text-slate-900">{{ $student->school ?: '—' }}</dd></div>
                    <div class="flex justify-between gap-4"><dt class="text-slate-500">{{ __('Grade / batch') }}</dt><dd class="text-right font-medium text-slate-900">{{ $student->grade ?: '—' }}</dd></div>
                    <div class="flex justify-between gap-4"><dt class="text-slate-500">{{ __('Registered') }}</dt><dd class="text-right font-medium text-slate-900">{{ $student->created_at?->timezone(config('nexora.display_timezone'))->toFormattedDateString() }}</dd></div>
                    <div class="flex justify-between gap-4"><dt class="text-slate-500">{{ __('Last login') }}</dt><dd class="text-right font-medium text-slate-900">{{ $user->last_login_at?->timezone(config('nexora.display_timezone'))->diffForHumans() ?? __('Never') }}</dd></div>
                </dl>
            </x-ui.card>

            @if ($canMoney && ($admissionState !== 'none' || $asksAdmission))
                <x-ui.card :title="__('Admission fee')">
                    <div class="flex items-center justify-between gap-3">
                        @php $adm = ['paid' => ['green', __('Paid')], 'waived' => ['blue', __('Waived')], 'waiting' => ['amber', __('Slip waiting')], 'due' => ['red', __('Not paid')], 'none' => ['slate', __('Not asked')]][$admissionState]; @endphp
                        <x-ui.badge :color="$adm[0]">{{ $adm[1] }}</x-ui.badge>
                        @if ($admissionReceipt) <a href="{{ route('manage.payments.show', $admissionReceipt->payment_id) }}" class="text-xs font-medium text-accent-700 hover:underline">{{ $admissionReceipt->receipt_no }}</a> @endif
                    </div>
                    @if ($student->admission_note && $admissionState === 'waived') <p class="mt-2 text-xs text-slate-500">{{ $student->admission_note }}</p> @endif
                    @if (in_array($admissionState, ['due', 'none', 'waived'], true))
                        <div class="mt-4 space-y-3" x-data="{ waive: false }">
                            <div class="flex flex-wrap gap-2">
                                @if ($admissionState === 'due')
                                    <x-ui.button :href="route('manage.payments.office', $student)" size="sm" variant="secondary">{{ __('Take it') }}</x-ui.button>
                                    <x-ui.button type="button" size="sm" variant="ghost" x-on:click="waive = ! waive">{{ __('Waive') }}</x-ui.button>
                                @else
                                    <form method="POST" action="{{ route('manage.students.admission', $student) }}">@csrf @method('PUT')<input type="hidden" name="action" value="due">
                                        <x-ui.button size="sm" variant="secondary">{{ __('Ask for it') }}</x-ui.button></form>
                                @endif
                            </div>
                            <form x-show="waive" x-cloak method="POST" action="{{ route('manage.students.admission', $student) }}" class="space-y-2">
                                @csrf @method('PUT') <input type="hidden" name="action" value="waive">
                                <x-ui.input name="reason" :label="__('Why (e.g. scholarship)')" required maxlength="200" />
                                <x-ui.button size="sm">{{ __('Waive the admission fee') }}</x-ui.button>
                            </form>
                        </div>
                    @endif
                </x-ui.card>
            @endif

            @if ($canEdit)
                <x-ui.card :title="__('Edit details')" x-data="{ open: false }">
                    <x-ui.button type="button" variant="secondary" icon="settings" block x-show="! open" x-on:click="open = true">{{ __('Edit profile') }}</x-ui.button>
                    <form x-cloak x-show="open" method="POST" action="{{ route('manage.students.update', $student) }}" enctype="multipart/form-data" class="space-y-6">
                        @csrf
                        @method('PUT')
                        <x-ui.image-upload name="photo" :label="__('Photo')" shape="circle" :current="$user->photoUrl()" />
                        <x-ui.input name="name" :label="__('Name')" :value="$user->name" required />
                        <div class="rounded-xl bg-amber-50 p-3 text-xs text-amber-800 ring-1 ring-amber-200">
                            {{ __('Change the mobile or email here only when the student cannot get a code (e.g. a lost phone). Check who you are talking to first. It is written in the log.') }}
                        </div>
                        <x-ui.input name="phone" type="tel" inputmode="tel" :label="__('Mobile number (login)')" :value="\App\Support\Phone::display($user->phone)" required />
                        <x-ui.input name="email" type="email" :label="__('Email (login, optional)')" :value="$user->email" />
                        @include('student.profile._fields', ['student' => $student])
                        <x-ui.button icon="check" block>{{ __('Save') }}</x-ui.button>
                    </form>
                </x-ui.card>
            @endif

            @if ($isOwner)
                <x-ui.card :title="__('Account')">
                    @if ($resetLink)
                        <div x-data="{ copied: false }" class="mb-4 space-y-2">
                            <p class="text-sm text-slate-600">{{ __('Send this link to the student. It works once, for 24 hours.') }}</p>
                            <input type="text" readonly value="{{ $resetLink }}" x-ref="link"
                                class="block h-10 w-full rounded-xl border-0 bg-slate-50 px-3 font-mono text-xs text-slate-700 ring-1 ring-inset ring-slate-200">
                            <x-ui.button type="button" variant="secondary" size="sm" icon="link"
                                x-on:click="navigator.clipboard.writeText($refs.link.value); copied = true">
                                <span x-text="copied ? @js(__('Copied')) : @js(__('Copy link'))"></span>
                            </x-ui.button>
                        </div>
                    @endif
                    <div class="flex flex-wrap gap-2">
                        @if ($user->isActive())
                            <form method="POST" action="{{ route('manage.students.reset-link', $student) }}">
                                @csrf
                                <x-ui.button variant="secondary" size="sm" icon="link">{{ __('New password link') }}</x-ui.button>
                            </form>
                        @endif
                        <form method="POST" action="{{ route('manage.students.status', $student) }}">
                            @csrf
                            @method('PUT')
                            <input type="hidden" name="active" value="{{ $user->isActive() ? 0 : 1 }}">
                            <x-ui.button variant="ghost" size="sm">{{ $user->isActive() ? __('Deactivate') : __('Activate') }}</x-ui.button>
                        </form>
                    </div>
                </x-ui.card>
            @endif
        </div>

        {{-- Right: classes --}}
        <div class="space-y-6">
            @error('month')
                <div class="flex items-center gap-2 rounded-2xl bg-amber-50 px-4 py-3 text-sm text-amber-800 ring-1 ring-amber-200"><x-ui.icon name="alert" class="size-5 shrink-0" /> {{ $message }}</div>
            @enderror

            @forelse ($enrolments as $enrolment)
                @php
                    $offering = $enrolment->offering;
                    $grant = $enrolment->overrides->first(fn ($o) => $o->type === AccessOverride::GRANT && $o->isActive());
                    $block = $enrolment->overrides->first(fn ($o) => $o->type === AccessOverride::BLOCK && $o->isActive());
                    $active = $enrolment->isActive();
                @endphp
                <x-ui.card :padding="false" class="{{ $active ? '' : 'opacity-70' }}">
                    <div class="flex flex-wrap items-start justify-between gap-3 border-b border-slate-100 px-5 py-4 sm:px-6">
                        <div class="min-w-0">
                            <p class="font-semibold text-slate-900">{{ $offering->title }}</p>
                            <p class="text-sm text-slate-500">
                                @if ($enrolment->feeOption)
                                    <span class="font-medium text-slate-700">{{ $enrolment->feeOption->label() }}</span>
                                @else
                                    {{ $offering->feeLabel() }}
                                @endif
                                @if ($offering->instructor) · {{ $offering->instructor->name }} @endif
                                · {{ __('Joined :date', ['date' => ($enrolment->enrolled_at ?? $enrolment->created_at)?->timezone(config('nexora.display_timezone'))->toFormattedDateString()]) }}
                            </p>
                        </div>
                        <div class="flex flex-wrap gap-1.5">
                            @if (! $active) <x-ui.badge color="red">{{ $enrolment->status->label() }}</x-ui.badge> @endif
                            @if ($block) <x-ui.badge color="red">{{ __('Blocked') }}</x-ui.badge> @endif
                            @if ($grant) <x-ui.badge color="amber">{{ __('Temporary access until :date', ['date' => $grant->until->toFormattedDateString()]) }}</x-ui.badge> @endif
                        </div>
                    </div>

                    @if ($offering->isClass() && count($months[$enrolment->id]))
                        <div class="flex flex-wrap gap-2 px-5 py-4 sm:px-6">
                            @foreach ($months[$enrolment->id] as $row)
                                @php [$color, $label] = $badge[$row['status']]; @endphp
                                <div class="flex items-center gap-2 rounded-xl bg-slate-50 px-3 py-2 text-sm ring-1 ring-slate-200/70">
                                    <span class="font-medium text-slate-700">{{ Month::label($row['month']) }}</span>
                                    <x-ui.badge :color="$color">{{ $label }}</x-ui.badge>
                                    @if ($row['status'] === MonthStatus::FREE && $row['period'])
                                        <form method="POST" action="{{ route('manage.enrolments.free.remove', [$enrolment, $row['period']]) }}">
                                            @csrf
                                            @method('DELETE')
                                            <button class="text-xs font-medium text-slate-500 hover:text-red-600" title="{{ __('Take back') }}"><x-ui.icon name="x" class="size-3.5" /></button>
                                        </form>
                                    @endif
                                </div>
                            @endforeach
                        </div>
                    @endif

                    @if ($active && $canFees && $offering->fees->isNotEmpty())
                        <form method="POST" action="{{ route('manage.enrolments.fee', $enrolment) }}" class="flex flex-wrap items-end gap-2 border-t border-slate-100 px-5 py-4 sm:px-6">
                            @csrf
                            @method('PUT')
                            <x-ui.select name="offering_fee_id" :label="__('Fee for this student')" class="min-w-56 flex-1"
                                :options="$offering->fees->mapWithKeys(fn ($f) => [$f->id => $f->label()])->all()"
                                :value="$enrolment->offering_fee_id"
                                :placeholder="__('Class fee · :fee', ['fee' => $offering->feeLabel()])" />
                            <x-ui.button variant="secondary" icon="check">{{ __('Change fee') }}</x-ui.button>
                        </form>
                    @endif

                    @if ($seesPayments && $enrolment->paymentLines->isNotEmpty())
                        <div class="border-t border-slate-100 px-5 py-3 sm:px-6">
                            <p class="text-xs font-semibold uppercase tracking-wide text-slate-500">{{ __('Payments') }}</p>
                            @foreach ($enrolment->paymentLines as $line)
                                @php $p = $line->payment; @endphp
                                <div class="mt-2 flex flex-wrap items-center gap-2 text-sm">
                                    <span class="min-w-0 flex-1 text-slate-700">{{ $line->monthsLabel() }} · {{ $line->amountLabel() }} · {{ $p->method === 'slip' ? __('Slip') : __('Office') }}</span>
                                    <x-ui.badge :color="match ($p->status) { 'approved' => 'green', 'rejected', 'void' => 'red', default => 'amber' }">{{ match ($p->status) { 'approved' => __('Paid'), 'rejected' => __('Rejected'), 'void' => __('VOID'), default => __('Waiting') } }}</x-ui.badge>
                                    @if ($canMoney)
                                        <a href="{{ route('manage.payments.show', $p) }}" class="text-xs font-medium text-accent-700 hover:underline">{{ $p->isApproved() ? $p->receipt_no : __('Open') }}</a>
                                    @elseif ($p->isApproved())
                                        <span class="text-xs text-slate-500">{{ $p->receipt_no }}</span>
                                    @endif
                                </div>
                            @endforeach
                        </div>
                    @endif

                    @if ($active)
                        <div class="grid gap-4 border-t border-slate-100 px-5 py-4 sm:px-6 md:grid-cols-2" x-data="{ open: null }">
                            <div class="flex flex-wrap gap-2 md:col-span-2">
                                @if ($offering->isClass())
                                    <x-ui.button type="button" variant="secondary" size="sm" x-on:click="open = open === 'free' ? null : 'free'">{{ __('Free month') }}</x-ui.button>
                                @endif
                                @if ($grant)
                                    <form method="POST" action="{{ route('manage.enrolments.override.revoke', [$enrolment, $grant]) }}">@csrf @method('DELETE')<x-ui.button variant="secondary" size="sm">{{ __('End temporary access') }}</x-ui.button></form>
                                @else
                                    <x-ui.button type="button" variant="secondary" size="sm" x-on:click="open = open === 'grant' ? null : 'grant'">{{ __('Temporary access') }}</x-ui.button>
                                @endif
                                @if ($block)
                                    <form method="POST" action="{{ route('manage.enrolments.override.revoke', [$enrolment, $block]) }}">@csrf @method('DELETE')<x-ui.button variant="secondary" size="sm">{{ __('Unblock') }}</x-ui.button></form>
                                @else
                                    <x-ui.button type="button" variant="ghost" size="sm" x-on:click="open = open === 'block' ? null : 'block'">{{ __('Block') }}</x-ui.button>
                                @endif
                                <form method="POST" action="{{ route('manage.enrolments.status', $enrolment) }}" class="ml-auto">
                                    @csrf @method('PUT')
                                    <input type="hidden" name="active" value="0">
                                    <x-ui.button variant="ghost" size="sm">{{ __('Remove from class') }}</x-ui.button>
                                </form>
                            </div>

                            <form x-cloak x-show="open === 'free'" method="POST" action="{{ route('manage.enrolments.free', $enrolment) }}" class="flex items-end gap-2 md:col-span-2">
                                @csrf
                                <x-ui.select name="month" :label="__('Month to give free')" :options="$freeMonths" :value="Month::current()" class="flex-1" />
                                <x-ui.button icon="check">{{ __('Give free') }}</x-ui.button>
                            </form>

                            <form x-cloak x-show="open === 'grant'" method="POST" action="{{ route('manage.enrolments.override', $enrolment) }}" class="grid items-end gap-2 sm:grid-cols-[10rem_1fr_auto] md:col-span-2">
                                @csrf
                                <input type="hidden" name="type" value="grant">
                                <x-ui.input name="until" type="date" :label="__('Until')" :min="$today" :value="Month::today()->addDays(10)->toDateString()" required />
                                <x-ui.input name="reason" :label="__('Note')" :placeholder="__('e.g. Will pay by the 10th')" />
                                <x-ui.button icon="check">{{ __('Give access') }}</x-ui.button>
                            </form>

                            <form x-cloak x-show="open === 'block'" method="POST" action="{{ route('manage.enrolments.override', $enrolment) }}" class="grid items-end gap-2 sm:grid-cols-[1fr_auto] md:col-span-2">
                                @csrf
                                <input type="hidden" name="type" value="block">
                                <x-ui.input name="reason" :label="__('Reason (only staff see it)')" />
                                <x-ui.button variant="danger" icon="shield">{{ __('Block') }}</x-ui.button>
                            </form>
                        </div>
                    @else
                        <div class="border-t border-slate-100 px-5 py-4 sm:px-6">
                            <form method="POST" action="{{ route('manage.enrolments.status', $enrolment) }}">
                                @csrf @method('PUT')
                                <input type="hidden" name="active" value="1">
                                <x-ui.button variant="secondary" size="sm">{{ __('Bring back to the class') }}</x-ui.button>
                            </form>
                        </div>
                    @endif
                </x-ui.card>
            @empty
                <x-ui.card>
                    <x-ui.empty-state icon="book" :title="__('Not in any of your classes')" />
                </x-ui.card>
            @endforelse

            @if ($joinable->isNotEmpty())
                <x-ui.card :title="__('Add to a class')">
                    @php
                        $feeChoices = $joinable->mapWithKeys(fn ($o) => [$o->id => $o->fees->map(fn ($f) => ['id' => $f->id, 'label' => $f->label()])->values()]);
                    @endphp
                    <form method="POST" action="{{ route('manage.students.enrol', $student) }}" class="space-y-3"
                          x-data="{ cls: '', fees: @js($feeChoices), fee: '' }">
                        @csrf
                        <x-ui.select name="offering_id" :label="__('Class')" :options="$joinable->pluck('title', 'id')->all()" :placeholder="__('Pick a class')" x-model="cls" x-on:change="fee = ''" required />
                        @if ($canFees)
                            <div x-show="cls && fees[cls] && fees[cls].length" x-cloak>
                                <label class="text-sm font-medium text-slate-700">{{ __('Fee') }}</label>
                                <select name="offering_fee_id" x-model="fee" class="mt-1.5 h-11 w-full rounded-xl border-0 px-3.5 text-sm ring-1 ring-slate-200 focus:ring-2 focus:ring-ink-500">
                                    <option value="">{{ __('Class fee') }}</option>
                                    <template x-for="f in (fees[cls] || [])" :key="f.id"><option x-bind:value="f.id" x-text="f.label"></option></template>
                                </select>
                                <p class="mt-1 text-xs text-slate-500">{{ __('E.g. a special offer or a free card for this student.') }}</p>
                            </div>
                        @endif
                        <x-ui.button icon="plus" block>{{ __('Add to the class') }}</x-ui.button>
                    </form>
                </x-ui.card>
            @endif
        </div>
    </div>
</x-layouts.manage>
