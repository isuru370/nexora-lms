@php
    $fee = $enrolment->feeAmount();
    $accounts = $site->bank_accounts ?? [];
    $max = \App\Models\Payment::MAX_MONTHS;
@endphp
<x-layouts.student :title="__('Pay for :class', ['class' => $offering->title])">
    <form method="POST" action="{{ route('student.pay.store', $offering) }}" enctype="multipart/form-data" class="mx-auto max-w-2xl space-y-6"
          x-data="{
              picked: @js(old('months', [$months[0]])), fee: {{ $fee }}, max: {{ $max }}, working: false, name: '',
              async pick(input) {
                  this.working = true;
                  const file = await window.shrinkInput(input);
                  this.working = false;
                  this.name = file ? file.name : '';
              },
          }">
        @csrf

        <div>
            <a href="{{ route('tenant.offerings.show', $offering) }}" class="text-sm font-medium text-slate-500 hover:text-slate-800">← {{ $offering->title }}</a>
            <h1 class="mt-2 text-2xl font-semibold tracking-tight text-slate-900">{{ __('Pay the class fee') }}</h1>
        </div>

        {{-- 1. Months --}}
        <x-ui.card :title="__('1. Which months?')" :description="__('Up to :max months at once.', ['max' => $max])">
            <div class="grid gap-2 sm:grid-cols-2">
                @foreach ($months as $m)
                    <label class="flex cursor-pointer items-center gap-3 rounded-2xl px-4 py-3 ring-1 transition"
                        x-bind:class="picked.includes('{{ $m }}') ? 'bg-accent-50/60 ring-2 ring-accent-500' : 'ring-slate-200 hover:bg-slate-50'">
                        <input type="checkbox" name="months[]" value="{{ $m }}" x-model="picked" class="size-4 rounded border-slate-300 text-accent-600 focus:ring-accent-500"
                            x-bind:disabled="! picked.includes('{{ $m }}') && picked.length >= max">
                        <span class="flex-1 text-sm font-medium text-slate-900">{{ \App\Support\Month::label($m) }}</span>
                        <span class="text-sm text-slate-500">{{ \App\Support\Money::lkr($fee) }}</span>
                    </label>
                @endforeach
            </div>
            @error('months') <p class="mt-2 text-sm text-red-600">{{ $message }}</p> @enderror
            <div class="mt-4 flex items-center justify-between rounded-2xl bg-slate-50 px-4 py-3 ring-1 ring-slate-200">
                <span class="text-sm font-medium text-slate-600">{{ __('Total to pay') }}</span>
                <span class="text-2xl font-semibold text-slate-900">LKR <span x-text="(picked.length * fee).toLocaleString('en-LK')"></span></span>
            </div>
        </x-ui.card>

        {{-- 2. Bank --}}
        <x-ui.card :title="__('2. Pay into this account')">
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
            <p class="mt-3 text-sm text-slate-600">{{ $site->payment_note ?: __('Write your student number (:code) as the reference.', ['code' => $enrolment->student->student_code]) }}</p>
        </x-ui.card>

        {{-- 3. Slip --}}
        <x-ui.card :title="__('3. Send a photo of the slip')">
            <div class="space-y-5">
                <label class="flex cursor-pointer flex-col items-center gap-2 rounded-2xl border-2 border-dashed border-slate-300 px-4 py-8 text-center transition hover:border-accent-400 hover:bg-accent-50/40">
                    <x-ui.icon name="upload" class="size-7 text-slate-400" />
                    <span class="text-sm font-semibold text-slate-900" x-text="working ? @js(__('Getting it ready…')) : (name || @js(__('Take a photo or choose a file')))"></span>
                    <span class="text-xs text-slate-500">{{ __('Photo (JPG, PNG) or PDF') }}</span>
                    <input type="file" name="slip" accept="image/*,application/pdf" class="sr-only" required
                        x-on:change="pick($event.target)">
                </label>
                @error('slip') <p class="text-sm text-red-600">{{ $message }}</p> @enderror
                <div class="grid gap-5 sm:grid-cols-2">
                    <x-ui.input name="paid_on" type="date" :label="__('Paid on (optional)')" :value="old('paid_on', now(config('nexora.display_timezone'))->toDateString())" />
                    <x-ui.input name="bank_ref" :label="__('Reference on the slip (optional)')" />
                </div>
            </div>
        </x-ui.card>

        <x-ui.button block size="lg" icon="check" x-bind:disabled="picked.length === 0 || working">{{ __('Send the slip') }}</x-ui.button>
        <p class="text-center text-xs text-slate-500">{{ __('The class opens for these months when the slip is approved.') }}</p>
    </form>
</x-layouts.student>
