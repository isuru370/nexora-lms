{{-- The student's months for this class and their payments. $pay from Tenant\OfferingController::payBox --}}
@php
    $chip = [
        'paid' => ['bg-emerald-50 text-emerald-800 ring-emerald-200', 'check-circle', __('Paid')],
        'free' => ['bg-emerald-50 text-emerald-800 ring-emerald-200', 'check-circle', __('Free')],
        'waiting' => ['bg-amber-50 text-amber-800 ring-amber-200', 'clock', __('Checking')],
        'due' => ['bg-white text-slate-700 ring-slate-200', 'wallet', __('Not paid')],
    ];
    $latest = $pay['lines']->first();
    $rejected = $latest && $latest->payment->status === 'rejected' ? $latest : null;
@endphp
<x-ui.card class="mt-6" :title="__('Payments')" :description="__('Your fee: :fee a month. A month opens when its payment is approved.', ['fee' => \App\Support\Money::lkr($pay['fee'])])">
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
