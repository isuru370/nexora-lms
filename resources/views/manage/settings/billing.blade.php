@php
    use App\Enums\TeacherStatus;
    $money = fn ($v) => \App\Support\Money::lkr($v);
    $current = $teacher->billing_cycle === 'yearly' ? $yearly : $monthly;
    $open = $invoices->firstWhere('status', 'unpaid');
    [$untilLabel, $until] = match ($teacher->status) {
        TeacherStatus::Trial => [__('Free trial until'), $teacher->trial_ends_on],
        TeacherStatus::Active => [__('Paid until'), $teacher->paid_until],
        TeacherStatus::Grace => [__('Pay by'), $teacher->grace_ends_on],
        default => [__('Locked'), null],
    };
@endphp
<x-layouts.manage :title="__('Settings')">
    @unless ($teacher->isLocked())
        @include('manage.settings._tabs', ['active' => 'billing'])
    @endunless

    <div class="mx-auto max-w-3xl space-y-6">
        <x-ui.card>
            <div class="flex flex-wrap items-start justify-between gap-4">
                <div>
                    <x-ui.badge :color="$teacher->status->color()">{{ $teacher->isBlocked() ? __('Blocked') : $teacher->status->label() }}</x-ui.badge>
                    <p class="mt-2 text-sm text-slate-500">{{ $untilLabel }}</p>
                    <p class="text-2xl font-semibold text-slate-900">{{ $until?->format('d M Y') ?? '—' }}</p>
                </div>
                <div class="text-right">
                    <p class="text-sm text-slate-500">{{ __('Active students now') }}</p>
                    <p class="text-2xl font-semibold text-slate-900">{{ $monthly['students'] }}</p>
                    <p class="text-xs text-slate-500">{{ $monthly['tier'] }}</p>
                </div>
            </div>
            @if ($teacher->isBlocked())
                <p class="mt-4 rounded-xl bg-red-50 px-3 py-2 text-sm text-red-800 ring-1 ring-red-200">{{ $teacher->blocked_reason }}</p>
            @endif
        </x-ui.card>

        <x-ui.card :title="__('Your plan')" :description="__('The price follows your number of active students on the day the bill is made.')">
            <form method="POST" action="{{ route('manage.billing.cycle') }}" class="grid gap-3 sm:grid-cols-2" x-data="{ cycle: @js($teacher->billing_cycle ?: 'monthly') }">
                @csrf @method('PUT')
                @foreach (['monthly' => [__('Monthly'), $monthly, __('/ month')], 'yearly' => [__('Yearly'), $yearly, __('/ year')]] as $value => [$label, $q, $per])
                    <label class="flex cursor-pointer flex-col gap-1 rounded-2xl p-4 ring-1 transition"
                        x-bind:class="cycle === '{{ $value }}' ? 'bg-accent-50/60 ring-2 ring-accent-500' : 'ring-slate-200 hover:bg-slate-50'">
                        <input type="radio" name="billing_cycle" value="{{ $value }}" x-model="cycle" class="sr-only" x-on:change="$el.form.submit()">
                        <span class="text-sm font-semibold text-slate-900">{{ $label }}</span>
                        <span class="text-2xl font-semibold text-slate-900">{{ $money($q['amount']) }} <span class="text-sm font-normal text-slate-500">{{ $per }}</span></span>
                        @if ($q['discount']) <span class="text-xs font-medium text-emerald-700">{{ __(':p% off', ['p' => $q['discount']]) }}</span> @endif
                    </label>
                @endforeach
            </form>
        </x-ui.card>

        @if ($open)
            <x-ui.card :title="__('To pay')" class="ring-2 ring-amber-300">
                <div class="flex flex-wrap items-center justify-between gap-3">
                    <div>
                        <p class="text-sm font-medium text-slate-900">{{ $open->number }} · {{ $open->periodLabel() }}</p>
                        <p class="text-xs text-slate-500">{{ $open->cycle === 'yearly' ? __('Yearly') : __('Monthly') }} · {{ $open->tier_label }}</p>
                    </div>
                    <p class="text-2xl font-semibold text-slate-900">{{ $open->amountLabel() }}</p>
                </div>
                <div class="mt-4 rounded-xl bg-slate-50 p-4 text-sm ring-1 ring-slate-200">
                    <p class="font-semibold text-slate-900">{{ __('How to pay') }}</p>
                    <p class="mt-1 whitespace-pre-line text-slate-700">{{ $pricing['bank_details'] ?: __('Contact us for the bank details.') }}</p>
                    <p class="mt-2 text-xs text-slate-500">{{ __('Write :number as the reference. We open the site as soon as the payment is seen.', ['number' => $open->number]) }}</p>
                </div>
            </x-ui.card>
        @endif

        <x-ui.card :title="__('Bills')" :padding="false">
            @forelse ($invoices as $invoice)
                <div class="flex flex-wrap items-center gap-3 border-b border-slate-100 px-5 py-3 text-sm last:border-0 sm:px-6">
                    <div class="min-w-0 flex-1">
                        <p class="font-medium text-slate-900">{{ $invoice->number }} · {{ $invoice->periodLabel() }}</p>
                        <p class="text-xs text-slate-500">{{ __(':n active students', ['n' => $invoice->students_count]) }} @if ($invoice->paid_at) · {{ __('Paid :date', ['date' => $invoice->paid_at->format('d M Y')]) }} @endif</p>
                    </div>
                    <span class="font-semibold tabular-nums text-slate-900">{{ $invoice->amountLabel() }}</span>
                    <x-ui.badge :color="$invoice->isPaid() ? 'green' : 'amber'">{{ $invoice->isPaid() ? __('Paid') : __('Unpaid') }}</x-ui.badge>
                </div>
            @empty
                <p class="px-6 py-6 text-center text-sm text-slate-500">{{ __('No bills yet. The first one comes when the free trial ends.') }}</p>
            @endforelse
        </x-ui.card>

        <x-ui.card :title="__('Price list')">
            @include('partials.pricing-table', ['pricing' => $pricing])
            <a href="{{ \App\Support\Domains::centralUrl('terms') }}" target="_blank" class="mt-3 inline-block text-sm font-medium text-accent-700 hover:underline">{{ __('Terms of service') }}</a>
        </x-ui.card>
    </div>
</x-layouts.manage>
