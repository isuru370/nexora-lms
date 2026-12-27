@php
    $accounts = $site->bank_accounts ?? [];
    $max = \App\Models\Payment::MAX_MONTHS;
    $fees = $classes->mapWithKeys(fn ($row) => [$row['enrolment']->id => $row['fee']]);
    $itemPrices = $classes->flatMap(fn ($row) => $row['items'])->mapWithKeys(fn ($i) => [$i->id => (float) $i->amount]);
    $picked = collect($picked)->map(fn ($months) => array_values((array) $months))->all();
@endphp
<x-layouts.student :title="__('Pay class fees')">
    <form method="POST" action="{{ route('student.pay.store') }}" enctype="multipart/form-data" class="mx-auto max-w-2xl space-y-6"
          x-data="{
              picked: @js((object) $picked), fees: @js($fees), max: {{ $max }}, working: false, name: '',
              items: @js($pickedItems), prices: @js((object) $itemPrices->all()), admission: {{ (float) ($admission ?? 0) }},
              hasItem(id) { return this.items.includes(id) },
              toggleItem(id) { this.items = this.hasItem(id) ? this.items.filter(x => x !== id) : [...this.items, id] },
              has(id, m) { return (this.picked[id] || []).includes(m) },
              toggle(id, m) {
                  const list = this.picked[id] || [];
                  this.picked[id] = list.includes(m) ? list.filter(x => x !== m) : (list.length < this.max ? [...list, m] : list);
              },
              full(id, m) { return ! this.has(id, m) && (this.picked[id] || []).length >= this.max },
              total() {
                  return this.admission
                      + Object.entries(this.picked).reduce((sum, [id, list]) => sum + list.length * (this.fees[id] || 0), 0)
                      + this.items.reduce((sum, id) => sum + (this.prices[id] || 0), 0);
              },
              count() { return (this.admission ? 1 : 0) + this.items.length + Object.values(this.picked).reduce((n, list) => n + list.length, 0) },
              async pick(input) {
                  this.working = true;
                  const file = await window.shrinkInput(input);
                  this.working = false;
                  this.name = file ? file.name : '';
              },
          }">
        @csrf

        <div>
            <a href="{{ $back }}" class="text-sm font-medium text-slate-500 hover:text-slate-800">← {{ __('Back') }}</a>
            <h1 class="mt-2 text-2xl font-semibold tracking-tight text-slate-900">{{ __('Pay class fees') }}</h1>
            <p class="mt-1 text-sm text-slate-500">{{ __('Pay for one class or several together, with one slip.') }}</p>
        </div>

        {{-- 1. Classes and months --}}
        <x-ui.card :title="__('1. What are you paying for?')" :description="__('Up to :max months for each class.', ['max' => $max])" :padding="false">
            @if ($admission)
                <div class="flex items-center justify-between gap-3 border-b border-slate-100 bg-accent-50/50 px-5 py-4 sm:px-6">
                    <div class="min-w-0">
                        <p class="text-sm font-semibold text-slate-900">{{ __('Admission fee') }}</p>
                        <p class="text-xs text-slate-500">{{ $site->admission_note ?: __('Once only, when you join.') }}</p>
                    </div>
                    <span class="inline-flex shrink-0 items-center gap-1.5 rounded-xl bg-accent-600 px-3 py-1.5 text-sm font-semibold text-white"><x-ui.icon name="check" class="size-4" />{{ \App\Support\Money::lkr($admission) }}</span>
                </div>
            @endif
            @foreach ($classes as $row)
                @php $e = $row['enrolment']; @endphp
                <div class="border-b border-slate-100 px-5 py-4 last:border-0 sm:px-6">
                    <div class="flex items-center justify-between gap-3">
                        <p class="min-w-0 truncate text-sm font-semibold text-slate-900">{{ $e->offering->title }}</p>
                        @if ($row['months'] !== [])
                            <span class="shrink-0 text-xs text-slate-500">
                                {{ \App\Support\Money::lkr($row['fee']) }} / {{ __('month') }}
                                @if ($e->feeOption) · {{ $e->feeOption->name }} @endif
                            </span>
                        @endif
                    </div>
                    <div @class(['flex flex-wrap gap-2', 'mt-3' => $row['months'] !== []])>
                        @foreach ($row['months'] as $m)
                            <button type="button" x-on:click="toggle({{ $e->id }}, '{{ $m }}')" x-bind:disabled="full({{ $e->id }}, '{{ $m }}')"
                                class="rounded-xl px-3.5 py-2 text-sm font-medium ring-1 transition disabled:cursor-not-allowed disabled:opacity-40"
                                x-bind:class="has({{ $e->id }}, '{{ $m }}') ? 'bg-accent-600 text-white ring-accent-600' : 'bg-white text-slate-700 ring-slate-200 hover:bg-slate-50'"
                                x-bind:aria-pressed="has({{ $e->id }}, '{{ $m }}')">
                                {{ \App\Support\Month::label($m) }}
                            </button>
                            <template x-if="has({{ $e->id }}, '{{ $m }}')"><input type="hidden" name="lines[{{ $e->id }}][]" value="{{ $m }}"></template>
                        @endforeach
                    </div>
                    @if ($row['items']->isNotEmpty())
                        <div @class(['space-y-2', 'mt-3' => $row['months'] !== []])>
                            @foreach ($row['items'] as $item)
                                <button type="button" x-on:click="toggleItem({{ $item->id }})" x-bind:aria-pressed="hasItem({{ $item->id }})"
                                    class="flex w-full items-center justify-between gap-3 rounded-xl px-3.5 py-2.5 text-left text-sm ring-1 transition"
                                    x-bind:class="hasItem({{ $item->id }}) ? 'bg-accent-50 ring-2 ring-accent-500' : 'bg-white ring-slate-200 hover:bg-slate-50'">
                                    <span class="flex min-w-0 items-center gap-2.5">
                                        <span class="grid size-5 shrink-0 place-items-center rounded-md ring-1" x-bind:class="hasItem({{ $item->id }}) ? 'bg-accent-600 text-white ring-accent-600' : 'ring-slate-300'">
                                            <x-ui.icon name="check" class="size-3.5" x-show="hasItem({{ $item->id }})" />
                                        </span>
                                        <span class="truncate font-medium text-slate-800">{{ $item->name }}</span>
                                    </span>
                                    <span class="shrink-0 text-slate-600">{{ $item->amountLabel() }}</span>
                                </button>
                                <template x-if="hasItem({{ $item->id }})"><input type="hidden" name="items[]" value="{{ $item->id }}"></template>
                            @endforeach
                        </div>
                    @endif
                </div>
            @endforeach
            <div class="flex items-center justify-between gap-3 rounded-b-2xl bg-slate-50 px-5 py-4 sm:px-6">
                <span class="text-sm font-medium text-slate-600">{{ __('Total to pay') }}</span>
                <span class="text-2xl font-semibold text-slate-900">LKR <span x-text="total().toLocaleString('en-LK')"></span></span>
            </div>
        </x-ui.card>
        @error('months') <p class="-mt-4 text-sm text-red-600">{{ $message }}</p> @enderror
        @error('lines') <p class="-mt-4 text-sm text-red-600">{{ $message }}</p> @enderror
        @error('items') <p class="-mt-4 text-sm text-red-600">{{ $message }}</p> @enderror

        {{-- 2. Bank --}}
        <x-ui.card :title="__('2. Pay the total into this account')">
            @forelse ($accounts as $a)
                <dl class="grid gap-x-4 gap-y-2 rounded-2xl bg-slate-50 p-4 text-sm ring-1 ring-slate-200 sm:grid-cols-2 {{ $loop->first ? '' : 'mt-3' }}">
                    <div><dt class="text-xs text-slate-500">{{ __('Bank') }}</dt><dd class="font-medium text-slate-900">{{ $a['bank'] }} @if ($a['branch']) · {{ $a['branch'] }} @endif</dd></div>
                    <div><dt class="text-xs text-slate-500">{{ __('Account name') }}</dt><dd class="font-medium text-slate-900">{{ $a['name'] ?: $site->display_name }}</dd></div>
                    <div class="sm:col-span-2" x-data="{ copied: false }">
                        <dt class="text-xs text-slate-500">{{ __('Account number') }}</dt>
                        <dd class="flex items-center gap-3"><span class="font-mono text-lg font-semibold tracking-wide text-slate-900">{{ $a['number'] }}</span>
                            <button type="button" class="text-xs font-medium text-accent-700" x-on:click="navigator.clipboard?.writeText(@js($a['number'])); copied = true; setTimeout(() => copied = false, 1500)" x-text="copied ? @js(__('Copied')) : @js(__('Copy'))"></button>
                        </dd>
                    </div>
                </dl>
            @empty
                <p class="rounded-xl bg-amber-50 px-4 py-3 text-sm text-amber-800 ring-1 ring-amber-200">{{ __('The bank details are not added yet. Please ask :site how to pay.', ['site' => $site->display_name]) }}</p>
            @endforelse
            <p class="mt-3 text-sm text-slate-600">{{ $site->payment_note ?: __('Write your student number (:code) as the reference.', ['code' => $student->student_code]) }}</p>
        </x-ui.card>

        {{-- 3. Slip --}}
        <x-ui.card :title="__('3. Send a photo of the slip')">
            <div class="space-y-5">
                <label class="flex cursor-pointer flex-col items-center gap-2 rounded-2xl border-2 border-dashed border-slate-300 px-4 py-8 text-center transition hover:border-accent-400 hover:bg-accent-50/40">
                    <x-ui.icon name="upload" class="size-7 text-slate-400" />
                    <span class="text-sm font-semibold text-slate-900" x-text="working ? @js(__('Getting it ready…')) : (name || @js(__('Take a photo or choose a file')))"></span>
                    <span class="text-xs text-slate-500">{{ __('Photo (JPG, PNG) or PDF') }}</span>
                    <input type="file" name="slip" accept="image/*,application/pdf" class="sr-only" required x-on:change="pick($event.target)">
                </label>
                @error('slip') <p class="text-sm text-red-600">{{ $message }}</p> @enderror
                <div class="grid gap-5 sm:grid-cols-2">
                    <x-ui.input name="paid_on" type="date" :label="__('Paid on (optional)')" :value="old('paid_on', now(config('nexora.display_timezone'))->toDateString())" />
                    <x-ui.input name="bank_ref" :label="__('Reference on the slip (optional)')" />
                </div>
            </div>
        </x-ui.card>

        <x-ui.button block size="lg" icon="check" x-bind:disabled="count() === 0 || working">{{ __('Send the slip') }}</x-ui.button>
        <p class="text-center text-xs text-slate-500">{{ __('The classes open for these months when the slip is approved.') }}</p>
    </form>
</x-layouts.student>
