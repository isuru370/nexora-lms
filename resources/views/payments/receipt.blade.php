{{-- A printable receipt, for the student and for staff. --}}
@php $site = app(\App\Tenancy\CurrentTeacher::class)->require(); @endphp
<x-layouts.base :title="__('Receipt :no', ['no' => $payment->receipt_no])" class="bg-slate-100 print:bg-white">
    <main class="mx-auto max-w-xl px-4 py-8 print:p-0">
        <div class="mb-4 flex justify-between print:hidden">
            <a href="{{ $back }}" class="text-sm font-medium text-slate-600 hover:text-slate-900">← {{ __('Back') }}</a>
            <button onclick="window.print()" class="rounded-xl bg-ink-900 px-4 py-2 text-sm font-semibold text-white hover:bg-ink-800">{{ __('Print / save as PDF') }}</button>
        </div>
        <article class="relative overflow-hidden rounded-3xl bg-white p-8 shadow-card ring-1 ring-slate-200 print:rounded-none print:shadow-none print:ring-0">
            @if ($payment->receipt?->isVoid())
                <div class="pointer-events-none absolute inset-0 grid place-items-center">
                    <span class="-rotate-12 rounded-2xl border-8 border-red-500/60 px-8 py-2 text-7xl font-black tracking-widest text-red-500/60">VOID</span>
                </div>
            @endif
            <header class="flex items-start justify-between gap-4 border-b border-slate-200 pb-6">
                <div class="flex items-center gap-3">
                    <x-ui.avatar :src="$site->logoUrl() ?? $site->photoUrl()" :initials="$site->initials()" size="lg" />
                    <div>
                        <p class="text-lg font-semibold text-slate-900">{{ $site->display_name }}</p>
                        @if ($site->whatsapp) <p class="text-xs text-slate-500">{{ \App\Support\Phone::display($site->whatsapp) }}</p> @endif
                    </div>
                </div>
                <div class="text-right">
                    <p class="text-xs font-semibold uppercase tracking-wide text-slate-500">{{ __('Receipt') }}</p>
                    <p class="text-lg font-semibold text-slate-900">{{ $payment->receipt_no }}</p>
                    <p class="text-xs text-slate-500">{{ ($payment->receipt?->issued_at ?? $payment->reviewed_at)?->timezone(config('nexora.display_timezone'))->format('d M Y') }}</p>
                </div>
            </header>

            <dl class="mt-6 space-y-3 text-sm">
                <div class="flex justify-between gap-4"><dt class="text-slate-500">{{ __('Student') }}</dt><dd class="text-right font-medium text-slate-900">{{ $payment->payerName() }}@if ($payment->student) · {{ $payment->student->student_code }}@endif</dd></div>
                <div class="flex justify-between gap-4"><dt class="text-slate-500">{{ __('Paid by') }}</dt><dd class="font-medium text-slate-900">{{ ['cash' => __('Cash'), 'bank' => __('Bank transfer'), 'slip' => __('Bank transfer (slip)')][$payment->method] ?? $payment->method }}</dd></div>
                @if ($payment->bank_ref) <div class="flex justify-between gap-4"><dt class="text-slate-500">{{ __('Reference') }}</dt><dd class="font-medium text-slate-900">{{ $payment->bank_ref }}</dd></div> @endif
                <div class="flex justify-between gap-4"><dt class="text-slate-500">{{ __('Checked by') }}</dt><dd class="font-medium text-slate-900">{{ $payment->reviewer?->name }}</dd></div>
            </dl>

            <div class="mt-6 space-y-2 text-sm">
                @foreach ($payment->lines as $line)
                    <div class="flex justify-between gap-4 rounded-xl border-b border-slate-100 pb-2">
                        <div class="min-w-0">
                            @if ($line->kind === 'class_fee')
                                <p class="font-medium text-slate-900">{{ $line->offering?->title }}</p><p class="text-xs text-slate-500">{{ $line->monthsLabel() }}</p>
                            @elseif ($line->kind === 'item')
                                <p class="font-medium text-slate-900">{{ $line->label }}</p><p class="text-xs text-slate-500">{{ $line->offering?->title }}</p>
                            @else
                                <p class="font-medium text-slate-900">{{ $line->title() }}</p>
                            @endif
                        </div>
                        <span class="shrink-0 font-medium tabular-nums text-slate-900">{{ $line->amountLabel() }}</span>
                    </div>
                @endforeach
            </div>

            <div class="mt-6 flex items-center justify-between rounded-2xl bg-slate-50 px-5 py-4 ring-1 ring-slate-200">
                <span class="text-sm font-medium text-slate-600">{{ __('Amount paid') }}</span>
                <span class="text-2xl font-semibold text-slate-900">{{ $payment->amountLabel() }}</span>
            </div>
            <p class="mt-6 text-center text-xs text-slate-400">{{ __('Thank you!') }}</p>
        </article>
    </main>
</x-layouts.base>
