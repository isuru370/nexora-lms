@php
    use App\Http\Controllers\Manage\ReceiptController;
    use App\Support\Money;
    $keep = array_filter($f);
@endphp
<x-layouts.manage :title="__('Receipts')" :subtitle="__('Every receipt: class fees, admission, class extras and other income.')">
    <x-slot:actions>
        <x-ui.button :href="route('manage.receipts.print', $keep)" variant="secondary" size="sm" icon="receipt">{{ __('PDF') }}</x-ui.button>
        <x-ui.button :href="route('manage.receipts.excel', $keep)" size="sm" icon="download">{{ __('Excel') }}</x-ui.button>
    </x-slot:actions>

    @include('manage.payments._tabs', ['active' => 'receipts'])

    <form method="GET" class="mb-5 grid gap-3 sm:grid-cols-2 lg:grid-cols-[9.5rem_9.5rem_1fr_1fr_1fr_auto]">
        <x-ui.input name="from" type="date" :label="__('From')" :value="$f['from']" />
        <x-ui.input name="to" type="date" :label="__('To')" :value="$f['to']" />
        <x-ui.select name="kind" :label="__('For')" :options="ReceiptController::kindLabels()" :value="$f['kind']" :placeholder="__('Everything')" />
        <x-ui.select name="method" :label="__('Paid by')" :options="['slip' => __('Bank slip'), 'cash' => __('Cash'), 'bank' => __('Bank')]" :value="$f['method']" :placeholder="__('Any')" />
        <x-ui.select name="class" :label="__('Class')" :options="$classes->pluck('title', 'id')->all()" :value="$f['class']" :placeholder="__('All classes')" />
        <div class="flex items-end"><x-ui.button variant="secondary" icon="search">{{ __('Show') }}</x-ui.button></div>
        <div class="sm:col-span-2 lg:col-span-6">
            <input type="search" name="q" value="{{ $f['q'] }}" placeholder="{{ __('Receipt number, name or student number') }}"
                   class="h-11 w-full rounded-xl border-0 px-3.5 text-sm ring-1 ring-slate-200 focus:ring-2 focus:ring-ink-500">
        </div>
    </form>

    <div class="mb-5 grid grid-cols-3 gap-3">
        <div class="rounded-2xl bg-white px-4 py-3 shadow-card ring-1 ring-slate-200/70"><p class="text-xs font-medium text-slate-500">{{ __('Total') }}</p><p class="mt-1 text-2xl font-semibold text-slate-900">{{ Money::lkr($total) }}</p></div>
        <div class="rounded-2xl bg-white px-4 py-3 shadow-card ring-1 ring-slate-200/70"><p class="text-xs font-medium text-slate-500">{{ __('Receipts') }}</p><p class="mt-1 text-2xl font-semibold text-slate-900">{{ $count }}</p></div>
        <div class="rounded-2xl bg-white px-4 py-3 shadow-card ring-1 ring-slate-200/70"><p class="text-xs font-medium text-slate-500">{{ __('Void') }}</p><p class="mt-1 text-2xl font-semibold text-slate-900">{{ $voids }}</p></div>
    </div>

    <x-ui.card :padding="false">
        @forelse ($receipts as $r)
            <a href="{{ route('manage.payments.show', $r->payment_id) }}" class="flex flex-wrap items-center gap-4 border-b border-slate-100 px-5 py-3.5 transition last:border-0 hover:bg-slate-50 sm:px-6">
                <span @class(['w-24 shrink-0 font-mono text-sm font-semibold', 'text-slate-900' => ! $r->isVoid(), 'text-slate-400 line-through' => $r->isVoid()])>{{ $r->receipt_no }}</span>
                <div class="min-w-0 flex-1">
                    <p class="truncate text-sm font-medium text-slate-900">{{ $r->payment->payerName() }} @if ($r->payment->student) <span class="font-normal text-slate-500">· {{ $r->payment->student->student_code }}</span> @endif</p>
                    <p class="truncate text-xs text-slate-500">{{ $r->payment->summary() }} · {{ ReceiptController::methodLabel($r->method) }} · {{ $r->issued_at->timezone(config('nexora.display_timezone'))->format('d M Y, g:i A') }}</p>
                </div>
                <span @class(['text-sm font-semibold tabular-nums', 'text-slate-900' => ! $r->isVoid(), 'text-slate-400 line-through' => $r->isVoid()])>{{ $r->amountLabel() }}</span>
                @if ($r->isVoid()) <x-ui.badge color="red">{{ __('VOID') }}</x-ui.badge> @endif
            </a>
        @empty
            <x-ui.empty-state icon="receipt" :title="__('No receipts in these days')" />
        @endforelse
    </x-ui.card>
    @if ($receipts->hasPages()) <div class="mt-4">{{ $receipts->links() }}</div> @endif
</x-layouts.manage>
