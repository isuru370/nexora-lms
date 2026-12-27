@php
    use App\Support\Money;
    use App\Support\Month;

    $max = \App\Models\Payment::MAX_MONTHS;
    $fees = $classes->mapWithKeys(fn ($row) => [$row['enrolment']->id => $row['fee']]);
    $prices = $classes->flatMap(fn ($row) => $row['items'])->mapWithKeys(fn ($i) => [$i->id => (float) $i->amount]);
@endphp
<x-layouts.manage :title="__('Take a payment')" :subtitle="$student->user->name.' · '.$student->student_code">
    <x-slot:actions>
        <x-ui.button :href="route('manage.students.show', $student)" variant="secondary" size="sm" icon="users">{{ __('Student') }}</x-ui.button>
    </x-slot:actions>

    <form method="POST" action="{{ route('manage.payments.office.store', $student) }}" class="mx-auto max-w-2xl space-y-6"
          x-data="{
              picked: {}, items: [], admission: false, fees: @js((object) $fees->all()), prices: @js((object) $prices->all()), fee: {{ (float) ($admission ?? 0) }}, max: {{ $max }},
              has(id, m) { return (this.picked[id] || []).includes(m) },
              toggle(id, m) { const l = this.picked[id] || []; this.picked[id] = l.includes(m) ? l.filter(x => x !== m) : (l.length < this.max ? [...l, m] : l) },
              hasItem(id) { return this.items.includes(id) },
              toggleItem(id) { this.items = this.hasItem(id) ? this.items.filter(x => x !== id) : [...this.items, id] },
              total() {
                  return (this.admission ? this.fee : 0)
                      + Object.entries(this.picked).reduce((s, [id, l]) => s + l.length * (this.fees[id] || 0), 0)
                      + this.items.reduce((s, id) => s + (this.prices[id] || 0), 0);
              },
          }">
        @csrf
        @foreach (['months', 'items'] as $key)
            @error($key) <div class="rounded-2xl bg-red-50 px-4 py-3 text-sm text-red-700 ring-1 ring-red-200">{{ $message }}</div> @enderror
        @endforeach

        <x-ui.card :title="__('What is it for?')" :padding="false">
            @if ($admission)
                <label class="flex cursor-pointer items-center justify-between gap-3 border-b border-slate-100 px-5 py-4 sm:px-6">
                    <span class="flex items-center gap-3">
                        <input type="checkbox" name="admission" value="1" x-model="admission" class="size-4 rounded border-slate-300 text-accent-600 focus:ring-accent-500">
                        <span class="text-sm font-semibold text-slate-900">{{ __('Admission fee') }}</span>
                    </span>
                    <span class="text-sm font-medium text-slate-700">{{ Money::lkr($admission) }}</span>
                </label>
            @elseif ($admissionState === 'waiting')
                <p class="border-b border-slate-100 px-5 py-3 text-sm text-amber-800 sm:px-6">{{ __('The admission fee is on a slip waiting to be checked.') }}</p>
            @endif

            @forelse ($classes as $row)
                @php $e = $row['enrolment']; @endphp
                <div class="border-b border-slate-100 px-5 py-4 last:border-0 sm:px-6">
                    <div class="flex items-center justify-between gap-3">
                        <p class="truncate text-sm font-semibold text-slate-900">{{ $e->offering->title }}</p>
                        @if ($row['months'] !== []) <span class="shrink-0 text-xs text-slate-500">{{ Money::lkr($row['fee']) }} / {{ __('month') }}@if ($e->feeOption) · {{ $e->feeOption->name }}@endif</span> @endif
                    </div>
                    @if ($row['months'] !== [])
                        <div class="mt-3 flex flex-wrap gap-2">
                            @foreach ($row['months'] as $m)
                                <button type="button" x-on:click="toggle({{ $e->id }}, '{{ $m }}')"
                                    class="rounded-xl px-3 py-1.5 text-sm font-medium ring-1 transition"
                                    x-bind:class="has({{ $e->id }}, '{{ $m }}') ? 'bg-accent-600 text-white ring-accent-600' : 'bg-white text-slate-700 ring-slate-200 hover:bg-slate-50'">{{ Month::label($m) }}</button>
                                <template x-if="has({{ $e->id }}, '{{ $m }}')"><input type="hidden" name="lines[{{ $e->id }}][]" value="{{ $m }}"></template>
                            @endforeach
                        </div>
                    @endif
                    @foreach ($row['items'] as $item)
                        <label class="mt-2 flex cursor-pointer items-center justify-between gap-3 rounded-xl px-3 py-2 text-sm ring-1 ring-slate-200 hover:bg-slate-50 has-[:checked]:bg-accent-50 has-[:checked]:ring-accent-400">
                            <span class="flex items-center gap-2.5">
                                <input type="checkbox" name="items[]" value="{{ $item->id }}" x-on:change="toggleItem({{ $item->id }})" class="size-4 rounded border-slate-300 text-accent-600 focus:ring-accent-500">
                                <span class="text-slate-800">{{ $item->name }}</span>
                                @unless ($item->online) <x-ui.badge>{{ __('Office only') }}</x-ui.badge> @endunless
                            </span>
                            <span class="text-slate-600">{{ $item->amountLabel() }}</span>
                        </label>
                    @endforeach
                </div>
            @empty
                @unless ($admission)
                    <p class="px-5 py-6 text-sm text-slate-500 sm:px-6">{{ __('Nothing open to pay: months are paid or waiting, and no extras are left.') }}
                        <a href="{{ route('manage.income.create', ['student' => $student->id]) }}" class="font-medium text-accent-700 hover:underline">{{ __('Other income') }}</a></p>
                @endunless
            @endforelse
        </x-ui.card>

        <x-ui.card>
            <div class="flex items-center justify-between">
                <span class="text-sm font-medium text-slate-600">{{ __('Total') }}</span>
                <span class="text-2xl font-semibold text-slate-900">LKR <span x-text="total().toLocaleString('en-LK')"></span></span>
            </div>
            <div class="mt-5 grid gap-4 sm:grid-cols-2">
                <x-ui.select name="method" :label="__('Paid by')" :options="['cash' => __('Cash'), 'bank' => __('Bank transfer')]" value="cash" />
                <x-ui.input name="note" :label="__('Note (optional)')" maxlength="200" />
            </div>
            <x-ui.button class="mt-5" block size="lg" icon="receipt" x-bind:disabled="total() <= 0">{{ __('Save and make a receipt') }}</x-ui.button>
        </x-ui.card>
    </form>
</x-layouts.manage>
