@php
    $editing = $offering->exists;
    $type = old('type', $offering->type?->value ?? 'class');
    $mediums = \App\Models\Offering::MEDIUMS;
    $delivery = old('delivery', $offering->delivery ?? 'live');
    $weekdayNames = [1 => __('Mon'), 2 => __('Tue'), 3 => __('Wed'), 4 => __('Thu'), 5 => __('Fri'), 6 => __('Sat'), 7 => __('Sun')];
    $chosenDays = array_map('intval', old('schedule.weekdays', []));
@endphp

<x-layouts.manage :title="$editing ? __('Edit :title', ['title' => $offering->title]) : __('New class')">
    <form method="POST" action="{{ $editing ? route('manage.classes.update', $offering) : route('manage.classes.store') }}"
          enctype="multipart/form-data" class="mx-auto max-w-3xl space-y-6" x-data="{ type: @js($type), delivery: @js($delivery), addSchedule: @js((bool) old('add_schedule', true)) }">
        @csrf
        @if ($editing)
            @method('PUT')
        @endif

        @unless ($editing)
            <x-ui.card :title="__('What are you creating?')">
                <div class="grid gap-3 sm:grid-cols-2">
                    @foreach ([
                        ['value' => 'class', 'icon' => 'calendar', 'title' => __('Monthly class'), 'text' => __('Runs month by month. Students pay every month.')],
                        ['value' => 'course', 'icon' => 'book', 'title' => __('Course'), 'text' => __('Fixed content. Students pay once.')],
                    ] as $option)
                        <label class="relative flex cursor-pointer gap-3 rounded-2xl p-4 ring-1 transition"
                               x-bind:class="type === '{{ $option['value'] }}' ? 'bg-accent-50/60 ring-2 ring-accent-500' : 'ring-slate-200 hover:bg-slate-50'">
                            <input type="radio" name="type" value="{{ $option['value'] }}" class="sr-only" x-model="type">
                            <span class="grid size-10 shrink-0 place-items-center rounded-xl"
                                  x-bind:class="type === '{{ $option['value'] }}' ? 'bg-accent-600 text-white' : 'bg-slate-100 text-slate-500'">
                                <x-ui.icon :name="$option['icon']" class="size-5" />
                            </span>
                            <span>
                                <span class="block font-semibold text-slate-900">{{ $option['title'] }}</span>
                                <span class="mt-0.5 block text-sm text-slate-500">{{ $option['text'] }}</span>
                            </span>
                        </label>
                    @endforeach
                </div>
                @error('type') <p class="mt-2 text-sm text-red-600">{{ $message }}</p> @enderror
            </x-ui.card>
        @endunless

        <x-ui.card :title="__('How is it taught?')">
            <div class="grid gap-3 sm:grid-cols-2">
                @foreach ([
                    ['value' => 'live', 'icon' => 'video', 'title' => __('Live on Zoom'), 'text' => __('Class days on a schedule. Add the YouTube recording after each day.')],
                    ['value' => 'recorded', 'icon' => 'play', 'title' => __('Videos only'), 'text' => __('No schedule. You add YouTube videos as lessons.')],
                ] as $option)
                    <label class="relative flex cursor-pointer gap-3 rounded-2xl p-4 ring-1 transition"
                           x-bind:class="delivery === '{{ $option['value'] }}' ? 'bg-accent-50/60 ring-2 ring-accent-500' : 'ring-slate-200 hover:bg-slate-50'">
                        <input type="radio" name="delivery" value="{{ $option['value'] }}" class="sr-only" x-model="delivery">
                        <span class="grid size-10 shrink-0 place-items-center rounded-xl"
                              x-bind:class="delivery === '{{ $option['value'] }}' ? 'bg-accent-600 text-white' : 'bg-slate-100 text-slate-500'">
                            <x-ui.icon :name="$option['icon']" class="size-5" />
                        </span>
                        <span>
                            <span class="block font-semibold text-slate-900">{{ $option['title'] }}</span>
                            <span class="mt-0.5 block text-sm text-slate-500">{{ $option['text'] }}</span>
                        </span>
                    </label>
                @endforeach
            </div>
            @error('delivery') <p class="mt-2 text-sm text-red-600">{{ $message }}</p> @enderror
        </x-ui.card>

        <x-ui.card :title="__('Details')">
            <div class="space-y-5">
                <x-ui.input name="title" :label="__('Title')" :value="$offering->title" :placeholder="__('e.g. 2027 A/L Physics Theory')" required />

                @if ($instructors->isNotEmpty())
                    @php
                        $tShare = old('teacher_share', $offering->teacher_share !== null ? rtrim(rtrim((string) $offering->teacher_share, '0'), '.') : '');
                        $iShare = old('institute_share', $tShare !== '' ? rtrim(rtrim((string) (100 - (float) $tShare), '0'), '.') : '');
                    @endphp
                    <div x-data="{ teacher: @js((string) old('instructor_id', $offering->instructor_id ?? '')), t: @js((string) $tShare), i: @js((string) $iShare),
                                   fromT() { this.i = this.t === '' ? '' : String(Math.round((100 - Number(this.t)) * 100) / 100) },
                                   fromI() { this.t = this.i === '' ? '' : String(Math.round((100 - Number(this.i)) * 100) / 100) },
                                   get total() { return (Number(this.t) || 0) + (Number(this.i) || 0) } }" class="space-y-5">
                        <x-ui.select name="instructor_id" :label="__('Teacher')"
                            :options="$instructors->pluck('name', 'id')->all()" :value="$offering->instructor_id"
                            :placeholder="__('The institute (no teacher)')" x-model="teacher"
                            :hint="__('The teacher sees and manages this class in their own panel.')" />
                        <div x-show="teacher" x-cloak>
                            <div class="grid max-w-md grid-cols-2 gap-4">
                                <label class="block">
                                    <span class="text-sm font-medium text-slate-700">{{ __('Teacher share') }} <span class="text-red-600">*</span></span>
                                    <span class="relative mt-1.5 block"><input type="number" name="teacher_share" min="0" max="100" step="0.01" x-model="t" x-on:input="fromT()" x-bind:required="!! teacher"
                                        class="h-11 w-full rounded-xl border-0 pr-9 pl-3.5 text-[15px] ring-1 ring-slate-200 focus:ring-2 focus:ring-ink-500"><span class="absolute top-2.5 right-3.5 text-slate-400">%</span></span>
                                </label>
                                <label class="block">
                                    <span class="text-sm font-medium text-slate-700">{{ __('Institute share') }} <span class="text-red-600">*</span></span>
                                    <span class="relative mt-1.5 block"><input type="number" name="institute_share" min="0" max="100" step="0.01" x-model="i" x-on:input="fromI()" x-bind:required="!! teacher"
                                        class="h-11 w-full rounded-xl border-0 pr-9 pl-3.5 text-[15px] ring-1 ring-slate-200 focus:ring-2 focus:ring-ink-500"><span class="absolute top-2.5 right-3.5 text-slate-400">%</span></span>
                                </label>
                            </div>
                            <p class="mt-1.5 text-sm" x-bind:class="total === 100 ? 'text-slate-500' : 'text-red-600'"
                               x-text="total === 100 ? @js(__('Each payment for this class is split like this when it comes in (fees and extras).')) : @js(__('The two must add up to 100%.')) + ' (' + total + '%)'"></p>
                            @error('teacher_share') <p class="mt-1 text-sm text-red-600">{{ $message }}</p> @enderror
                        </div>
                    </div>
                @endif

                <div class="grid gap-5 sm:grid-cols-3">
                    <x-ui.input name="subject" :label="__('Subject')" :value="$offering->subject" list="subjects" :placeholder="__('e.g. Physics')" required />
                    <x-ui.input name="grade" :label="__('Grade / batch')" :value="$offering->grade" :placeholder="__('e.g. 2027 A/L')" />
                    <x-ui.select name="medium" :label="__('Medium')" :options="$mediums" :value="$offering->medium" :placeholder="__('Any')" />
                </div>
                <datalist id="subjects">
                    @foreach ($subjects as $subject)
                        <option value="{{ $subject }}"></option>
                    @endforeach
                </datalist>

                <div class="grid gap-5 sm:grid-cols-2">
                    <div>
                        <x-ui.input name="fee" type="text" inputmode="decimal" :label="__('Fee')" prefix="LKR" :value="$offering->fee !== null ? rtrim(rtrim((string) $offering->fee, '0'), '.') : ''" required />
                        <p class="mt-1.5 text-sm text-slate-500" x-text="type === 'class' ? @js(__('Every student pays this, unless you give them another fee below.')) : @js(__('Charged once.'))"></p>
                    </div>
                    <div x-show="type === 'course'" x-cloak>
                        <x-ui.input name="access_days" type="number" min="1" :label="__('Access for (days)')" :value="$offering->access_days" :hint="__('Leave empty for lifetime access.')" />
                    </div>
                </div>

                <x-ui.image-upload name="cover" :label="__('Class picture')" shape="wide" :current="$offering->coverUrl()"
                    :hint="__('Shown on the class card. 1280 × 720 (16:9) is best. JPG or PNG, up to 4 MB.')" />

                <x-ui.textarea name="description" :label="__('Description')" :value="$offering->description" :max="2000" rows="4"
                    :placeholder="__('What students will learn, class times, what is included…')" />

                <div class="grid gap-5 sm:grid-cols-2" x-show="delivery === 'recorded'">
                    <x-ui.input name="starts_on" type="date" :label="__('Starts on')" :value="$offering->starts_on?->toDateString()" :hint="__('Optional')" />
                    <x-ui.input name="ends_on" type="date" :label="__('Ends on')" :value="$offering->ends_on?->toDateString()" :hint="__('Optional')" />
                </div>
            </div>
        </x-ui.card>

        @if (auth()->user()->hasPermission('payments'))
            @php
                $feeRows = old('fees', $offering->exists
                    ? $offering->fees->map(fn ($f) => ['id' => $f->id, 'name' => $f->name, 'amount' => rtrim(rtrim((string) $f->amount, '0'), '.')])->all()
                    : []);
            @endphp
            <x-ui.card :title="__('Other fees')"
                :description="__('E.g. Sibling discount, Scholarship, or a Free card (amount 0). On the Students page you give a student one of these instead of the class fee.')">
                <div x-data="{ rows: @js(array_values($feeRows)) }" class="space-y-3">
                    <input type="hidden" name="fees_sent" value="1">
                    <template x-for="(row, i) in rows" :key="i">
                        <div class="grid grid-cols-[1fr_9rem_auto] items-start gap-2">
                            <input type="hidden" x-bind:name="`fees[${i}][id]`" x-bind:value="row.id ?? ''">
                            <input type="text" x-bind:name="`fees[${i}][name]`" x-model="row.name" maxlength="60" required
                                placeholder="{{ __('Name, e.g. Sibling discount') }}" aria-label="{{ __('Fee name') }}"
                                class="block h-11 w-full rounded-xl border-0 bg-white px-3.5 text-sm text-slate-900 shadow-sm ring-1 ring-inset ring-slate-200 focus:ring-2 focus:ring-accent-500">
                            <div class="flex h-11 items-center rounded-xl bg-white shadow-sm ring-1 ring-inset ring-slate-200 focus-within:ring-2 focus-within:ring-accent-500">
                                <span class="pl-3 text-xs text-slate-400">LKR</span>
                                <input type="text" inputmode="decimal" x-bind:name="`fees[${i}][amount]`" x-model="row.amount" required
                                    aria-label="{{ __('Amount') }}" placeholder="0"
                                    class="block h-full w-full rounded-xl border-0 bg-transparent px-2 text-sm text-slate-900 focus:ring-0">
                            </div>
                            <button type="button" x-on:click="rows.splice(i, 1)" class="grid size-11 place-items-center rounded-xl text-slate-400 hover:bg-slate-100 hover:text-red-600" title="{{ __('Remove') }}">
                                <x-ui.icon name="x" class="size-4" />
                            </button>
                            <p x-show="row.amount !== '' && Number(String(row.amount).replace(/,/g, '')) === 0" class="col-span-3 -mt-1 text-xs text-emerald-700">{{ __('Free card: every month open without paying.') }}</p>
                        </div>
                    </template>
                    @error('fees.*') <p class="text-sm text-red-600">{{ $message }}</p> @enderror
                    <x-ui.button type="button" variant="secondary" size="sm" icon="plus" x-on:click="rows.push({ id: null, name: '', amount: '' })">{{ __('Add a fee') }}</x-ui.button>
                    <p class="text-xs text-slate-500">{{ __('Removing a fee puts its students back on the class fee.') }}</p>
                </div>
            </x-ui.card>
        @endif

        <div x-show="type === 'class'" x-cloak>
            <x-ui.card :title="__('Access settings')" :description="__('You decide what students can watch. You can change this any time.')">
                <div class="space-y-6">
                    <div class="grid gap-5 sm:grid-cols-2">
                        <x-ui.select name="old_lessons_access" :label="__('Lessons of months a student paid for')"
                            :options="collect(\App\Enums\OldLessonsAccess::cases())->mapWithKeys(fn ($c) => [$c->value => $c->label()])->all()"
                            :value="$offering->old_lessons_access?->value ?? 'forever'"
                            :hint="__('Can they keep watching them later?')" />

                        <x-ui.select name="grace_days" :label="__('Grace days')"
                            :options="collect(range(0, 7))->mapWithKeys(fn ($d) => [$d => $d === 0 ? __('No grace days') : trans_choice('{1} First day of the month|[2,*] First :count days of the month', $d, ['count' => $d])])->all()"
                            :value="$offering->grace_days ?? 0"
                            :hint="__('New month stays open for students who paid last month.')" />
                    </div>

                    <x-ui.toggle name="past_lessons_access" :checked="$offering->past_lessons_access"
                        :label="__('New students can watch earlier months')"
                        :hint="__('Paying for a month also opens all lessons before it (backlog).')" />
                </div>
            </x-ui.card>
        </div>
        <template x-if="type === 'course'">
            <div>
                <input type="hidden" name="old_lessons_access" value="forever">
                <input type="hidden" name="past_lessons_access" value="0">
                <input type="hidden" name="grace_days" value="0">
            </div>
        </template>

        @unless ($editing)
            <div x-show="delivery === 'live'" x-cloak>
                <x-ui.card :title="__('Live schedule')" :description="__('Every class day is made now. Zoom meetings are made :days days before each day. You can change, cancel or add days later.', ['days' => config('nexora.zoom.days_ahead')])">
                    <input type="hidden" name="add_schedule" value="0">
                    <label class="flex cursor-pointer items-center gap-3 text-sm font-medium text-slate-700">
                        <input type="checkbox" name="add_schedule" value="1" x-model="addSchedule" class="size-4 rounded border-slate-300 text-accent-600 focus:ring-accent-500">
                        {{ __('Make the schedule now') }}
                    </label>

                    <div x-show="addSchedule" class="mt-5 space-y-5">
                        <div class="grid gap-5 sm:grid-cols-2">
                            <x-ui.input name="schedule[starts_on]" type="date" :label="__('From')" x-bind:required="delivery === 'live' && addSchedule" />
                            <x-ui.input name="schedule[ends_on]" type="date" :label="__('To')" :hint="__('Up to :years years.', ['years' => \App\Services\Live\LiveSchedule::MAX_YEARS])" x-bind:required="delivery === 'live' && addSchedule" />
                        </div>
                        <fieldset>
                            <legend class="text-sm font-medium text-slate-700">{{ __('Days') }}</legend>
                            <div class="mt-2 flex flex-wrap gap-2">
                                @foreach ($weekdayNames as $n => $name)
                                    <label class="cursor-pointer select-none">
                                        <input type="checkbox" name="schedule[weekdays][]" value="{{ $n }}" class="peer sr-only" @checked(in_array($n, $chosenDays, true))>
                                        <span class="block rounded-xl px-3.5 py-2 text-sm font-medium text-slate-700 ring-1 ring-slate-200 transition peer-checked:bg-accent-600 peer-checked:text-white peer-checked:ring-accent-600 peer-focus-visible:ring-2 peer-focus-visible:ring-accent-500">{{ $name }}</span>
                                    </label>
                                @endforeach
                            </div>
                            @error('schedule.weekdays') <p class="mt-1.5 text-sm text-red-600">{{ $message }}</p> @enderror
                        </fieldset>
                        <div class="grid gap-5 sm:grid-cols-2">
                            <x-ui.input name="schedule[start_time]" type="time" :label="__('Starts at')" value="08:00" />
                            <x-ui.input name="schedule[end_time]" type="time" :label="__('Ends at')" value="12:00" />
                        </div>
                    </div>
                </x-ui.card>
            </div>
        @endunless

        <x-ui.card>
            <x-ui.toggle name="is_published" :checked="$offering->is_published"
                :label="__('Published')" :hint="__('Show it on your site. Turn off to keep it as a draft.')" />
        </x-ui.card>

        <div class="flex items-center justify-between gap-3">
            <div>
                @if ($editing)
                    <x-ui.button type="button" variant="ghost" class="text-red-600 hover:bg-red-50 hover:text-red-700"
                        onclick="if (confirm(@js(__('Delete this class and its lessons?')))) document.getElementById('delete-offering').submit()">{{ __('Delete') }}</x-ui.button>
                @endif
            </div>
            <div class="flex gap-3">
                <x-ui.button :href="$editing ? route('manage.classes.show', $offering) : route('manage.classes.index')" variant="secondary">{{ __('Cancel') }}</x-ui.button>
                <x-ui.button icon="check">{{ $editing ? __('Save') : __('Create') }}</x-ui.button>
            </div>
        </div>
    </form>

    @if ($editing)
        <form id="delete-offering" method="POST" action="{{ route('manage.classes.destroy', $offering) }}" class="hidden">
            @csrf
            @method('DELETE')
        </form>
    @endif
</x-layouts.manage>
