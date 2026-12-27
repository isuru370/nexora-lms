@php
    $student = $payment->student;
    $fee = $payment->enrolment?->feeAmount();
    $expected = $fee !== null ? $fee * count($payment->months) : null;
@endphp
<x-layouts.manage :title="$student->user->name" :subtitle="$payment->offering->title.' · '.$payment->monthsLabel()">
    <x-slot:actions>
        <x-ui.button :href="route('manage.students.show', $student)" variant="secondary" size="sm" icon="users">{{ __('Student') }}</x-ui.button>
        @if ($payment->isApproved())
            <x-ui.button :href="route('manage.payments.receipt', $payment)" size="sm" icon="receipt">{{ __('Receipt') }}</x-ui.button>
        @endif
    </x-slot:actions>

    @error('payment')
        <div class="mb-6 rounded-2xl bg-red-50 px-4 py-3 text-sm text-red-700 ring-1 ring-red-200">{{ $message }}</div>
    @enderror

    <div class="grid gap-6 lg:grid-cols-[1fr_22rem]">
        <x-ui.card :title="$payment->method === 'cash' ? __('Cash payment') : __('Slip')" :padding="false">
            @if ($payment->method === 'slip')
                @if ($payment->slipIsPdf())
                    <div class="p-6"><x-ui.button :href="route('manage.payments.slip', $payment)" target="_blank" icon="external">{{ __('Open the PDF slip') }}</x-ui.button></div>
                @else
                    <a href="{{ route('manage.payments.slip', $payment) }}" target="_blank" class="block bg-slate-900/5 p-3" title="{{ __('Open full size') }}">
                        <img src="{{ route('manage.payments.slip', $payment) }}" alt="{{ __('Payment slip') }}" class="mx-auto max-h-[70vh] rounded-xl object-contain">
                    </a>
                @endif
            @else
                <p class="p-6 text-sm text-slate-600">{{ __('Taken in cash by :name.', ['name' => $payment->reviewer?->name]) }}</p>
            @endif
        </x-ui.card>

        <div class="space-y-6">
            <x-ui.card>
                <dl class="space-y-3 text-sm">
                    <div class="flex justify-between gap-4"><dt class="text-slate-500">{{ __('Student') }}</dt><dd class="text-right font-medium text-slate-900">{{ $student->user->name }}<span class="block text-xs font-normal text-slate-500">{{ $student->student_code }}</span></dd></div>
                    <div class="flex justify-between gap-4"><dt class="text-slate-500">{{ __('Class') }}</dt><dd class="text-right font-medium text-slate-900">{{ $payment->offering->title }}</dd></div>
                    <div class="flex justify-between gap-4"><dt class="text-slate-500">{{ __('Months') }}</dt><dd class="text-right font-medium text-slate-900">{{ $payment->monthsLabel() }}</dd></div>
                    <div class="flex justify-between gap-4"><dt class="text-slate-500">{{ __('Amount') }}</dt><dd class="text-right font-semibold text-slate-900">{{ $payment->amountLabel() }}</dd></div>
                    @if ($payment->enrolment?->feeOption)
                        <div class="flex justify-between gap-4"><dt class="text-slate-500">{{ __('Fee') }}</dt><dd class="text-right font-medium text-slate-900">{{ $payment->enrolment->feeOption->label() }}</dd></div>
                    @endif
                    @if ($payment->paid_on)
                        <div class="flex justify-between gap-4"><dt class="text-slate-500">{{ __('Paid on') }}</dt><dd class="font-medium text-slate-900">{{ $payment->paid_on->format('d M Y') }}</dd></div>
                    @endif
                    @if ($payment->bank_ref)
                        <div class="flex justify-between gap-4"><dt class="text-slate-500">{{ __('Reference') }}</dt><dd class="font-medium text-slate-900">{{ $payment->bank_ref }}</dd></div>
                    @endif
                    <div class="flex justify-between gap-4"><dt class="text-slate-500">{{ __('Sent') }}</dt><dd class="font-medium text-slate-900">{{ $payment->created_at->timezone(config('nexora.display_timezone'))->format('d M Y H:i') }}</dd></div>
                    @if ($payment->reviewed_at)
                        <div class="flex justify-between gap-4"><dt class="text-slate-500">{{ __('Checked') }}</dt><dd class="text-right font-medium text-slate-900">{{ $payment->reviewer?->name }}<span class="block text-xs font-normal text-slate-500">{{ $payment->reviewed_at->timezone(config('nexora.display_timezone'))->format('d M Y H:i') }}</span></dd></div>
                    @endif
                </dl>
                @if ($payment->status === 'rejected')
                    <p class="mt-4 rounded-xl bg-red-50 px-3 py-2 text-sm text-red-800 ring-1 ring-red-200">{{ __('Rejected:') }} {{ $payment->reject_reason }}</p>
                @endif
            </x-ui.card>

            @if ($payment->isPending())
                <x-ui.card :title="__('Check it')">
                    <p class="mb-4 text-sm text-slate-600">{{ __('See that the money is in the bank account, and the amount is right (:fee for each month).', ['fee' => \App\Support\Money::lkr($fee ?? 0)]) }}</p>
                    <form method="POST" action="{{ route('manage.payments.approve', $payment) }}">
                        @csrf @method('PUT')
                        <x-ui.button icon="check" block size="lg">{{ __('Approve: the months are paid') }}</x-ui.button>
                    </form>
                    <form method="POST" action="{{ route('manage.payments.reject', $payment) }}" class="mt-4 space-y-3 border-t border-slate-100 pt-4" x-data="{ reason: '' }">
                        @csrf @method('PUT')
                        <div class="flex flex-wrap gap-1.5">
                            @foreach ([__('The amount is not right.'), __('The slip is not clear.'), __('The money is not in the account yet.'), __('This slip was already used.')] as $r)
                                <button type="button" class="rounded-lg px-2.5 py-1 text-xs text-slate-600 ring-1 ring-slate-200 hover:bg-slate-50" x-on:click="reason = @js($r)">{{ $r }}</button>
                            @endforeach
                        </div>
                        <x-ui.input name="reason" :label="__('Why (the student sees this)')" x-model="reason" required />
                        <x-ui.button variant="danger" block>{{ __('Reject') }}</x-ui.button>
                    </form>
                </x-ui.card>
            @endif
        </div>
    </div>
</x-layouts.manage>
