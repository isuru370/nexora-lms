@php use App\Support\Money; use App\Support\Month; @endphp
<x-layouts.manage :title="__('Expenses')" :subtitle="__('What :month cost. Together they cannot be more than its income less the teachers\' shares.', ['month' => Month::label($month)])">
    <x-slot:actions>
        <x-ui.button :href="route('manage.reports.index', ['month' => $month])" variant="secondary" size="sm" icon="layout">{{ __('Money report') }}</x-ui.button>
    </x-slot:actions>

    <form method="GET" class="mb-5">
        <label class="inline-block">
            <span class="text-xs font-medium text-slate-500">{{ __('Month') }}</span>
            <input type="month" name="month" value="{{ $month }}" max="{{ Month::current() }}" onchange="this.form.submit()"
                   class="mt-1 block h-11 rounded-xl border-0 px-3.5 text-sm ring-1 ring-slate-200 focus:ring-2 focus:ring-ink-500">
        </label>
    </form>

    @include('manage.expenses._tiles', ['p' => $p])

    <div class="mt-6 grid gap-6 lg:grid-cols-[22rem_1fr]">
        <x-ui.card :title="__('Add an expense')" :description="__('Left to spend in :month: :left', ['month' => Month::name($month), 'left' => Money::lkr(max(0, $p['profit']))])">
            <form method="POST" action="{{ route('manage.expenses.store') }}" enctype="multipart/form-data" class="space-y-4">
                @csrf
                <x-ui.select name="expense_category_id" :label="__('For')" :options="$categories->pluck('name', 'id')->all()" :placeholder="__('Pick one')" required />
                <x-ui.input name="amount" type="number" min="1" step="1" :label="__('Amount (LKR)')" required />
                <x-ui.input name="spent_on" type="date" :label="__('Date')" :value="old('spent_on', $month === Month::current() ? now(config('nexora.display_timezone'))->toDateString() : $month.'-01')"
                    max="{{ now(config('nexora.display_timezone'))->toDateString() }}" :hint="__('The month of this date is the month it counts in.')" required />
                <x-ui.select name="method" :label="__('Paid by')" :options="['cash' => __('Cash'), 'bank' => __('Bank')]" value="cash" />
                <x-ui.select name="offering_id" :label="__('Class (optional)')" :options="$classes->pluck('title', 'id')->all()" :placeholder="__('Not for one class')" />
                <x-ui.input name="note" :label="__('Note (optional)')" maxlength="200" />
                <label class="block">
                    <span class="text-sm font-medium text-slate-700">{{ __('Bill (optional)') }}</span>
                    <input type="file" name="bill" accept="image/*,application/pdf" class="mt-1.5 block w-full text-sm text-slate-600 file:mr-3 file:rounded-lg file:border-0 file:bg-slate-100 file:px-3 file:py-2 file:text-sm file:font-medium">
                    @error('bill') <span class="mt-1 block text-sm text-red-600">{{ $message }}</span> @enderror
                </label>
                <x-ui.button block icon="check">{{ __('Save') }}</x-ui.button>
                <p class="text-xs text-slate-500">{{ __('Change the list in Settings → Payments.') }}</p>
            </form>
        </x-ui.card>

        <x-ui.card :padding="false" :title="__(':month expenses', ['month' => Month::label($month)])">
            @forelse ($expenses as $e)
                <div x-data="{ voiding: false }" @class(['border-b border-slate-100 px-5 py-3.5 last:border-0 sm:px-6', 'opacity-60' => $e->isVoid()])>
                    <div class="flex flex-wrap items-center gap-3">
                        <div class="min-w-0 flex-1">
                            <p @class(['truncate text-sm font-medium text-slate-900', 'line-through' => $e->isVoid()])>{{ $e->category?->name }}@if ($e->offering) <span class="font-normal text-slate-500">· {{ $e->offering->title }}</span>@endif</p>
                            <p class="truncate text-xs text-slate-500">{{ $e->spent_on->format('d M Y') }} · {{ $e->method === 'cash' ? __('Cash') : __('Bank') }} · {{ $e->creator?->name }}@if ($e->note) · {{ $e->note }}@endif</p>
                            @if ($e->isVoid()) <p class="text-xs text-red-700">{{ __('VOID') }} · {{ $e->void_reason }}</p> @endif
                        </div>
                        <span @class(['text-sm font-semibold tabular-nums text-slate-900', 'line-through' => $e->isVoid()])>{{ $e->amountLabel() }}</span>
                        @if ($e->bill_path) <a href="{{ route('manage.expenses.bill', $e) }}" target="_blank" class="text-xs font-medium text-accent-700 hover:underline">{{ __('Bill') }}</a> @endif
                        @unless ($e->isVoid()) <button type="button" x-on:click="voiding = ! voiding" class="text-xs font-medium text-slate-500 hover:text-red-600">{{ __('Void') }}</button> @endunless
                    </div>
                    <form x-show="voiding" x-cloak method="POST" action="{{ route('manage.expenses.void', $e) }}" class="mt-3 flex flex-wrap items-end gap-2">
                        @csrf @method('PUT')
                        <x-ui.input name="reason" :label="__('Why')" required maxlength="200" class="min-w-56 flex-1" />
                        <x-ui.button variant="danger" size="sm">{{ __('Void') }}</x-ui.button>
                    </form>
                </div>
            @empty
                <x-ui.empty-state icon="wallet" :title="__('No expenses in :month', ['month' => Month::label($month)])" />
            @endforelse
        </x-ui.card>
    </div>
</x-layouts.manage>
