@php $accounts = old('accounts', $teacher->bank_accounts ?: [['bank' => '', 'branch' => '', 'name' => '', 'number' => '']]); @endphp
<x-layouts.manage :title="__('Settings')">
    @include('manage.settings._tabs', ['active' => 'payments'])

    <form method="POST" action="{{ route('manage.settings.payments.update') }}" class="mx-auto max-w-3xl space-y-6" x-data="{ accounts: @js(array_values($accounts)) }">
        @csrf
        @method('PUT')
        <x-ui.card :title="__('Bank accounts')" :description="__('Students pay the class fee into one of these and send a photo of the slip. Up to 2 accounts.')">
            <div class="space-y-5">
                <template x-for="(a, i) in accounts" :key="i">
                    <div class="rounded-2xl p-4 ring-1 ring-slate-200">
                        <div class="mb-3 flex items-center justify-between">
                            <p class="text-sm font-semibold text-slate-900" x-text="@js(__('Account')) + ' ' + (i + 1)"></p>
                            <button type="button" x-show="accounts.length > 1" x-on:click="accounts.splice(i, 1)" class="text-xs font-medium text-slate-500 hover:text-red-600">{{ __('Remove') }}</button>
                        </div>
                        <div class="grid gap-4 sm:grid-cols-2">
                            @foreach (['bank' => [__('Bank'), __('e.g. Bank of Ceylon')], 'branch' => [__('Branch'), __('e.g. Kandy')], 'name' => [__('Account name'), __('e.g. Savidya Institute')], 'number' => [__('Account number'), '0001234567']] as $field => [$label, $ph])
                                <label class="block">
                                    <span class="text-sm font-medium text-slate-700">{{ $label }}</span>
                                    <input type="text" x-bind:name="`accounts[${i}][{{ $field }}]`" x-model="a.{{ $field }}" placeholder="{{ $ph }}"
                                        class="mt-1.5 h-11 w-full rounded-xl border-0 px-3.5 text-[15px] ring-1 ring-slate-200 focus:ring-2 focus:ring-ink-500">
                                </label>
                            @endforeach
                        </div>
                    </div>
                </template>
                <x-ui.button type="button" variant="secondary" size="sm" icon="plus" x-show="accounts.length < 2" x-on:click="accounts.push({ bank: '', branch: '', name: '', number: '' })">{{ __('Add another account') }}</x-ui.button>
                <x-ui.textarea name="payment_note" :label="__('Note for students (optional)')" :value="$teacher->payment_note" :max="300" rows="2"
                    :placeholder="__('e.g. Write your student number as the reference. Slips are checked within a day.')" />
            </div>
        </x-ui.card>

        <x-ui.card :title="__('Admission fee')" :description="__('Paid once by each student, with their first payment (online or at the office).')">
            <div class="space-y-5" x-data="{ on: @js((bool) old('admission_on', $teacher->admission_on)) }">
                <label class="flex cursor-pointer items-start justify-between gap-4">
                    <span><span class="block text-sm font-medium text-slate-800">{{ __('Ask new students for an admission fee') }}</span>
                        <span class="mt-0.5 block text-sm text-slate-500">{{ __('Students who register after you turn this on. Older students are not asked; you can ask one from their page.') }}</span></span>
                    <input type="hidden" name="admission_on" x-bind:value="on ? 1 : 0">
                    <button type="button" role="switch" x-bind:aria-checked="on" x-on:click="on = ! on" class="relative mt-0.5 inline-flex h-6 w-11 shrink-0 rounded-full transition" x-bind:class="on ? 'bg-accent-600' : 'bg-slate-200'">
                        <span class="absolute top-0.5 left-0.5 size-5 rounded-full bg-white shadow transition" x-bind:class="on && 'translate-x-5'"></span>
                    </button>
                </label>
                <div x-show="on" x-cloak class="grid gap-5 sm:grid-cols-[12rem_1fr]">
                    <x-ui.input name="admission_fee" type="number" min="1" step="1" :label="__('Amount (LKR)')" :value="$teacher->admission_fee ? (int) $teacher->admission_fee : null" x-bind:required="on" />
                    <x-ui.input name="admission_note" :label="__('Note for students (optional)')" :value="$teacher->admission_note" maxlength="200" :placeholder="__('e.g. Once only. Includes the ID card.')" />
                </div>
            </div>
        </x-ui.card>

        <x-ui.card :title="__('Fee reminders')" :description="__('For students who have not paid a month. Send them from a class\'s Students list, or let them go by themselves once a month.')">
            <div class="space-y-5">
                <x-ui.textarea name="remind_text" :label="__('Message')" :value="$teacher->remind_text ?: \App\Services\Reminders\FeeReminders::DEFAULT_TEXT" :max="300" rows="3"
                    :hint="__('{name}, {class}, {month}, {amount} and {link} are filled in for each student.')" />
                <div x-data="{ on: @js((bool) old('auto_remind', $teacher->auto_remind)) }" class="space-y-4">
                    <label class="flex cursor-pointer items-start justify-between gap-4">
                        <span><span class="block text-sm font-medium text-slate-800">{{ __('Send reminders by themselves every month') }}</span>
                            <span class="mt-0.5 block text-sm text-slate-500">{{ __('At 9 AM on the day you pick, to every student who has not paid that month, in every class.') }}</span></span>
                        <input type="hidden" name="auto_remind" x-bind:value="on ? 1 : 0">
                        <button type="button" role="switch" x-bind:aria-checked="on" x-on:click="on = ! on" class="relative mt-0.5 inline-flex h-6 w-11 shrink-0 rounded-full transition" x-bind:class="on ? 'bg-accent-600' : 'bg-slate-200'">
                            <span class="absolute top-0.5 left-0.5 size-5 rounded-full bg-white shadow transition" x-bind:class="on && 'translate-x-5'"></span>
                        </button>
                    </label>
                    <div x-show="on" x-cloak class="grid gap-5 sm:grid-cols-[12rem_1fr] sm:items-end">
                        <x-ui.select name="auto_remind_day" :label="__('Day of the month')" :value="$teacher->auto_remind_day ?? 5"
                            :options="collect(range(1, 28))->mapWithKeys(fn ($d) => [$d => $d])->all()" />
                        <x-ui.toggle name="auto_remind_sms" :checked="$teacher->auto_remind_sms" :label="__('Also by SMS')"
                            :hint="\App\Services\Reminders\FeeReminders::smsReady() ? __('One SMS to each student who has not paid.') : __('No SMS provider yet: SMS are only written to the log.')" />
                    </div>
                </div>
            </div>
        </x-ui.card>

        @php $types = old('types', $incomeTypes->map(fn ($t) => ['id' => $t->id, 'name' => $t->name, 'default_amount' => $t->default_amount ? (int) $t->default_amount : '', 'is_active' => $t->is_active])->all()); @endphp
        <x-ui.card :title="__('Other income')" :description="__('Kinds of money you take at the office that are not class fees (seminars and tutes are added in each class).')"
                   x-data="{ types: @js(array_values($types)) }">
            <div class="space-y-2">
                <template x-for="(t, i) in types" :key="i">
                    <div class="grid grid-cols-[1fr_8rem_auto] items-center gap-2">
                        <input type="hidden" x-bind:name="`types[${i}][id]`" x-bind:value="t.id || ''">
                        <input type="text" x-bind:name="`types[${i}][name]`" x-model="t.name" placeholder="{{ __('e.g. ID card') }}" maxlength="60"
                               class="h-10 rounded-xl border-0 px-3 text-sm ring-1 ring-slate-200 focus:ring-2 focus:ring-ink-500" x-bind:class="! t.is_active && 'text-slate-400 line-through'">
                        <input type="number" min="0" step="1" x-bind:name="`types[${i}][default_amount]`" x-model="t.default_amount" placeholder="{{ __('Amount') }}"
                               class="h-10 rounded-xl border-0 px-3 text-sm ring-1 ring-slate-200 focus:ring-2 focus:ring-ink-500">
                        <label class="flex items-center gap-1.5 text-xs text-slate-600">
                            <input type="hidden" x-bind:name="`types[${i}][is_active]`" x-bind:value="t.is_active ? 1 : 0">
                            <input type="checkbox" x-model="t.is_active" class="size-4 rounded border-slate-300 text-accent-600"> {{ __('On') }}
                        </label>
                    </div>
                </template>
            </div>
            <x-ui.button type="button" variant="secondary" size="sm" icon="plus" class="mt-3" x-show="types.length < 20" x-on:click="types.push({ id: null, name: '', default_amount: '', is_active: true })">{{ __('Add a kind') }}</x-ui.button>
            @error('types') <p class="mt-2 text-sm text-red-600">{{ $message }}</p> @enderror
        </x-ui.card>

        @php $cats = old('categories', $expenseCategories->map(fn ($c) => ['id' => $c->id, 'name' => $c->name, 'is_active' => $c->is_active])->all()); @endphp
        <x-ui.card :title="__('Expense kinds')" :description="__('For the Expenses page (Zoom, ads, rent…).')" x-data="{ cats: @js(array_values($cats)) }">
            <div class="space-y-2">
                <template x-for="(c, i) in cats" :key="i">
                    <div class="grid grid-cols-[1fr_auto] items-center gap-2">
                        <input type="hidden" x-bind:name="`categories[${i}][id]`" x-bind:value="c.id || ''">
                        <input type="text" x-bind:name="`categories[${i}][name]`" x-model="c.name" placeholder="{{ __('e.g. Ads') }}" maxlength="60"
                               class="h-10 rounded-xl border-0 px-3 text-sm ring-1 ring-slate-200 focus:ring-2 focus:ring-ink-500" x-bind:class="! c.is_active && 'text-slate-400 line-through'">
                        <label class="flex items-center gap-1.5 text-xs text-slate-600">
                            <input type="hidden" x-bind:name="`categories[${i}][is_active]`" x-bind:value="c.is_active ? 1 : 0">
                            <input type="checkbox" x-model="c.is_active" class="size-4 rounded border-slate-300 text-accent-600"> {{ __('On') }}
                        </label>
                    </div>
                </template>
            </div>
            <x-ui.button type="button" variant="secondary" size="sm" icon="plus" class="mt-3" x-show="cats.length < 30" x-on:click="cats.push({ id: null, name: '', is_active: true })">{{ __('Add a kind') }}</x-ui.button>
        </x-ui.card>

        <div class="flex justify-end"><x-ui.button icon="check">{{ __('Save') }}</x-ui.button></div>
    </form>
</x-layouts.manage>
