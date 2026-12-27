{{-- The student's months for this class and their payments. $pay from Tenant\OfferingController::payBox --}}
@php
    $chip = [
        'paid' => ['bg-emerald-50 text-emerald-800 ring-emerald-200', 'check-circle', __('Paid')],
        'free' => ['bg-emerald-50 text-emerald-800 ring-emerald-200', 'check-circle', __('Free')],
        'waiting' => ['bg-amber-50 text-amber-800 ring-amber-200', 'clock', __('Checking')],
        'due' => ['bg-white text-slate-700 ring-slate-200', 'wallet', __('Not paid')],
    ];
    $latest = $pay['lines']->first();
    $itemChip = ['paid' => ['text-emerald-700', __('Paid')], 'waiting' => ['text-amber-700', __('Checking')], 'due' => ['text-slate-500', __('Not paid')]];
    $rejected = $latest && $latest->payment->status === 'rejected' ? $latest : null;
@endphp
<x-ui.card class="mt-6" :title="__('Payments')" :description="$pay['monthly'] ? __('Your fee: :fee a month. A month opens when its payment is approved.', ['fee' => \App\Support\Money::lkr($pay['fee'])]) : null">
    @if ($pay['monthly'])
    <div class="grid gap-3 sm:grid-cols-3">
        @foreach ($pay['months'] as $month => $state)
            @php [$classes, $icon, $label] = $chip[$state]; @endphp
            <div class="flex items-center gap-3 rounded-2xl px-4 py-3 ring-1 {{ $classes }}">
                <x-ui.icon :name="$icon" class="size-5 shrink-0" />
                <div class="min-w-0">
                    <p class="truncate text-sm font-semibold">{{ \App\Support\Month::label($month) }}</p>
                    <p class="text-xs opacity-80">{{ $label }}</p>
                </div>
            </div>
        @endforeach
    </div>
    @endif

    @if ($pay['items']->isNotEmpty())
        <div @class(['space-y-2', 'mt-5' => $pay['monthly']])>
            <p class="text-xs font-semibold uppercase tracking-wide text-slate-500">{{ __('Extras') }}</p>
            @foreach ($pay['items'] as $row)
                <div class="flex items-center justify-between gap-3 rounded-xl px-4 py-2.5 text-sm ring-1 ring-slate-200">
                    <span class="min-w-0 truncate font-medium text-slate-800">{{ $row['item']->name }}</span>
                    <span class="flex shrink-0 items-center gap-3"><span class="text-slate-600">{{ $row['item']->amountLabel() }}</span>
                        <span class="text-xs font-semibold {{ $itemChip[$row['state']][0] }}">{{ $itemChip[$row['state']][1] }}</span></span>
                </div>
            @endforeach
        </div>
    @endif

    @if ($rejected)
        <div class="mt-4 flex items-start gap-2 rounded-xl bg-red-50 px-4 py-3 text-sm text-red-800 ring-1 ring-red-200">
            <x-ui.icon name="alert" class="mt-0.5 size-4 shrink-0" />
            <span>{{ __('Your slip for :months was not accepted: :reason Please send a new one.', ['months' => $rejected->monthsLabel(), 'reason' => $rejected->payment->reject_reason]) }}</span>
        </div>
    @endif

    <div class="mt-5 flex flex-wrap items-center gap-3">
        @if ($pay['canPay'])
            <x-ui.button :href="route('student.pay', ['class' => $offering->slug])" icon="wallet">{{ __('Pay and send the slip') }}</x-ui.button>
        @endif
        <x-ui.button :href="route('student.payments')" variant="ghost" size="sm">{{ __('My payments and receipts') }}</x-ui.button>
    </div>
</x-ui.card>
