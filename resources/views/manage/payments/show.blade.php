@php
    $student = $payment->student;
    $expected = (float) $payment->lines->sum('amount');
    $receipt = $payment->receipt;
@endphp
<x-layouts.manage :title="$payment->payerName()" :subtitle="($receipt ? $receipt->receipt_no.' · ' : '').$payment->amountLabel()">
    <x-slot:actions>
        @if ($student)
            <x-ui.button :href="route('manage.students.show', $student)" variant="secondary" size="sm" icon="users">{{ __('Student') }}</x-ui.button>
        @endif
        @if ($receipt)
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
                <p class="p-6 text-sm text-slate-600">{{ __('Taken at the office (:how) by :name.', ['how' => \App\Http\Controllers\Manage\ReceiptController::methodLabel($payment->method), 'name' => $payment->reviewer?->name]) }}
                    @if ($payment->note) <span class="mt-2 block text-slate-500">{{ $payment->note }}</span> @endif</p>
            @endif
        </x-ui.card>

        <div class="space-y-6">
            <x-ui.card>
                <dl class="space-y-3 text-sm">
                    <div class="flex justify-between gap-4"><dt class="text-slate-500">{{ $student ? __('Student') : __('Paid by') }}</dt><dd class="text-right font-medium text-slate-900">{{ $payment->payerName() }}@if ($student)<span class="block text-xs font-normal text-slate-500">{{ $student->student_code }}</span>@endif</dd></div>
                @foreach ($payment->lines as $line)
                    <div class="flex justify-between gap-4 rounded-xl bg-slate-50 px-3 py-2.5 ring-1 ring-slate-200">
                        <div class="min-w-0">
                            @if ($line->kind === 'class_fee')
                                <p class="font-medium text-slate-900">{{ $line->offering?->title }}</p>
                                <p class="text-xs text-slate-500">{{ $line->monthsLabel() }} · {{ \App\Support\Money::lkr($line->enrolment?->feeAmount() ?? 0) }} / {{ __('month') }}@if ($line->enrolment?->feeOption) · {{ $line->enrolment->feeOption->name }}@endif</p>
                            @else
                                <p class="font-medium text-slate-900">{{ $line->kind === 'item' ? $line->label : $line->title() }}</p>
                                <p class="text-xs text-slate-500">{{ ['admission' => __('Admission fee, once'), 'item' => $line->offering?->title, 'income' => __('Other income')][$line->kind] ?? '' }}</p>
                            @endif
                        </div>
                        <span class="shrink-0 font-medium tabular-nums text-slate-900">{{ $line->amountLabel() }}</span>
                    </div>
                @endforeach
                    <div class="flex justify-between gap-4"><dt class="text-slate-500">{{ __('Total') }}</dt><dd class="text-right font-semibold text-slate-900">{{ $payment->amountLabel() }}</dd></div>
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
                @if ($receipt?->isVoid())
                    <p class="mt-4 rounded-xl bg-red-50 px-3 py-2 text-sm text-red-800 ring-1 ring-red-200">
                        <span class="font-semibold">{{ __('VOID') }}</span> · {{ $receipt->void_reason }}
                        <span class="block text-xs">{{ $receipt->voider?->name }} · {{ $receipt->voided_at->timezone(config('nexora.display_timezone'))->format('d M Y, g:i A') }}</span>
                    </p>
                @endif
            </x-ui.card>

            @if ($receipt && ! $receipt->isVoid())
                <x-ui.card :title="__('Void this receipt')">
                    <form method="POST" action="{{ route('manage.receipts.void', $receipt) }}" class="space-y-3"
                          x-data x-on:submit="if (! window.confirm(@js(__('Void :no? Its months and extras become not paid again.', ['no' => $receipt->receipt_no])))) $event.preventDefault()">
                        @csrf @method('PUT')
                        <p class="text-sm text-slate-600">{{ __('For a mistake. The receipt is kept as VOID; its months, admission and extras become not paid again.') }}</p>
                        <x-ui.input name="reason" :label="__('Why')" required maxlength="200" />
                        @error('receipt') <p class="text-sm text-red-600">{{ $message }}</p> @enderror
                        <x-ui.button variant="danger" size="sm">{{ __('Void') }}</x-ui.button>
                    </form>
                </x-ui.card>
            @endif

            @if ($payment->isPending())
                <x-ui.card :title="__('Check it')">
                    <p class="mb-4 text-sm text-slate-600">{{ __('See that :amount is in the bank account. Approving opens every class and month on this slip.', ['amount' => \App\Support\Money::lkr($expected)]) }}</p>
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
