<x-layouts.manage :title="__('Other income')" :subtitle="__('Money taken at the office that is not a class fee.')">
    <form method="POST" action="{{ route('manage.income.store') }}" class="mx-auto max-w-2xl space-y-6"
          x-data="{
              who: @js($student ? 'student' : (old('payer_name') ? 'name' : 'student')),
              picked: @js($student ? ['id' => $student->id, 'name' => $student->user?->name, 'code' => $student->student_code] : null),
              q: '', found: [], amounts: @js($types->mapWithKeys(fn ($t) => [$t->id => $t->default_amount ? (int) $t->default_amount : null])),
              amount: @js(old('amount')),
              async search() {
                  if (this.q.trim().length < 2) { this.found = []; return; }
                  const r = await fetch(@js(route('manage.income.students')) + '?q=' + encodeURIComponent(this.q.trim()), { headers: { Accept: 'application/json' } });
                  this.found = r.ok ? await r.json() : [];
              },
          }">
        @csrf
        <x-ui.card :title="__('What for?')">
            <div class="space-y-5">
                <label class="block">
                    <span class="text-sm font-medium text-slate-700">{{ __('Type') }} <span class="text-red-600">*</span></span>
                    <select name="income_type_id" required x-on:change="if (amounts[$event.target.value]) amount = amounts[$event.target.value]"
                            class="mt-1.5 h-11 w-full rounded-xl border-0 px-3.5 text-[15px] ring-1 ring-slate-200 focus:ring-2 focus:ring-ink-500">
                        <option value="">{{ __('Pick one') }}</option>
                        @foreach ($types as $t)
                            <option value="{{ $t->id }}" @selected((int) old('income_type_id') === $t->id)>{{ $t->name }}</option>
                        @endforeach
                    </select>
                    @error('income_type_id') <span class="mt-1 block text-sm text-red-600">{{ $message }}</span> @enderror
                    <span class="mt-1 block text-xs text-slate-500">{{ __('Change the list in Settings → Payments.') }}</span>
                </label>
                <label class="block">
                    <span class="text-sm font-medium text-slate-700">{{ __('Amount (LKR)') }} <span class="text-red-600">*</span></span>
                    <input type="number" name="amount" min="1" step="1" required x-model="amount" class="mt-1.5 h-11 w-full rounded-xl border-0 px-3.5 text-[15px] ring-1 ring-slate-200 focus:ring-2 focus:ring-ink-500">
                    @error('amount') <span class="mt-1 block text-sm text-red-600">{{ $message }}</span> @enderror
                </label>
            </div>
        </x-ui.card>

        <x-ui.card :title="__('Who paid?')">
            <div class="mb-4 flex gap-1 rounded-xl bg-slate-100 p-1 text-sm font-medium">
                <button type="button" x-on:click="who = 'student'" class="flex-1 rounded-lg px-3 py-1.5" x-bind:class="who === 'student' ? 'bg-white text-slate-900 shadow-sm' : 'text-slate-500'">{{ __('A student') }}</button>
                <button type="button" x-on:click="who = 'name'; picked = null" class="flex-1 rounded-lg px-3 py-1.5" x-bind:class="who === 'name' ? 'bg-white text-slate-900 shadow-sm' : 'text-slate-500'">{{ __('Someone else') }}</button>
            </div>
            <div x-show="who === 'student'">
                <template x-if="picked">
                    <div class="flex items-center justify-between rounded-xl bg-accent-50 px-3.5 py-2.5 text-sm ring-1 ring-accent-200">
                        <span x-text="picked.name + ' · ' + picked.code"></span>
                        <button type="button" x-on:click="picked = null" class="text-xs font-medium text-accent-800">{{ __('Change') }}</button>
                        <input type="hidden" name="student_id" x-bind:value="picked.id">
                    </div>
                </template>
                <div x-show="! picked" class="relative">
                    <input type="search" x-model="q" x-on:input.debounce.300ms="search()" placeholder="{{ __('Name or student number') }}" autocomplete="off"
                           class="h-11 w-full rounded-xl border-0 px-3.5 text-[15px] ring-1 ring-slate-200 focus:ring-2 focus:ring-ink-500">
                    <div x-show="found.length" x-cloak class="absolute z-10 mt-1 w-full rounded-xl bg-white p-1 shadow-float ring-1 ring-slate-200">
                        <template x-for="s in found" :key="s.id">
                            <button type="button" x-on:click="picked = s; q = ''; found = []" class="flex w-full justify-between rounded-lg px-3 py-2 text-left text-sm hover:bg-slate-50">
                                <span x-text="s.name"></span><span class="text-xs text-slate-500" x-text="s.code"></span>
                            </button>
                        </template>
                    </div>
                </div>
            </div>
            <div x-show="who === 'name'" x-cloak>
                <x-ui.input name="payer_name" :label="__('Name')" maxlength="100" x-bind:required="who === 'name'" />
            </div>
            @error('payer_name') <p class="mt-2 text-sm text-red-600">{{ $message }}</p> @enderror
        </x-ui.card>

        <x-ui.card>
            <div class="grid gap-4 sm:grid-cols-2">
                <x-ui.select name="method" :label="__('Paid by')" :options="['cash' => __('Cash'), 'bank' => __('Bank transfer')]" value="cash" />
                <x-ui.input name="note" :label="__('Note (optional)')" maxlength="200" />
            </div>
            <x-ui.button class="mt-5" block size="lg" icon="receipt">{{ __('Save and make a receipt') }}</x-ui.button>
        </x-ui.card>
    </form>
</x-layouts.manage>
