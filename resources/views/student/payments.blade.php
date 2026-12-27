<x-layouts.student :title="__('My payments')">
    <div class="mx-auto max-w-3xl">
        <h1 class="text-2xl font-semibold tracking-tight text-slate-900">{{ __('My payments') }}</h1>
        <x-ui.card class="mt-6" :padding="false">
            @forelse ($payments as $p)
                <div class="flex flex-wrap items-center gap-3 border-b border-slate-100 px-5 py-3.5 last:border-0 sm:px-6">
                    <div class="min-w-0 flex-1">
                        <p class="truncate text-sm font-medium text-slate-900">{{ $p->offering->title }}</p>
                        <p class="truncate text-xs text-slate-500">{{ $p->monthsLabel() }} · {{ $p->created_at->timezone(config('nexora.display_timezone'))->format('d M Y') }}</p>
                        @if ($p->status === 'rejected')
                            <p class="mt-1 text-xs text-red-700">{{ $p->reject_reason }}</p>
                        @endif
                    </div>
                    <span class="text-sm font-semibold tabular-nums text-slate-900">{{ $p->amountLabel() }}</span>
                    @if ($p->isApproved())
                        <x-ui.button :href="route('student.payments.receipt', $p)" variant="secondary" size="sm" icon="receipt">{{ $p->receipt_no }}</x-ui.button>
                    @elseif ($p->status === 'rejected')
                        <x-ui.badge color="red">{{ __('Not accepted') }}</x-ui.badge>
                    @else
                        <x-ui.badge color="amber">{{ __('Checking') }}</x-ui.badge>
                    @endif
                </div>
            @empty
                <x-ui.empty-state icon="wallet" :title="__('No payments yet')" :description="__('Open a class and press Pay to send a slip.')" />
            @endforelse
        </x-ui.card>
        @if ($payments->hasPages()) <div class="mt-4">{{ $payments->links() }}</div> @endif
    </div>
</x-layouts.student>
