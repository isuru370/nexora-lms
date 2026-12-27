{{-- Payments: slips to check, receipts, take money. --}}
<div class="mb-5 flex flex-wrap items-center gap-2">
    <a href="{{ route('manage.payments.index') }}" @class(['rounded-xl px-3.5 py-2 text-sm font-medium ring-1 transition', 'bg-white text-slate-900 ring-2 ring-accent-500' => $active === 'slips', 'text-slate-600 ring-slate-200 hover:bg-white' => $active !== 'slips'])>{{ __('Slips') }}</a>
    <a href="{{ route('manage.receipts.index') }}" @class(['rounded-xl px-3.5 py-2 text-sm font-medium ring-1 transition', 'bg-white text-slate-900 ring-2 ring-accent-500' => $active === 'receipts', 'text-slate-600 ring-slate-200 hover:bg-white' => $active !== 'receipts'])>{{ __('Receipts') }}</a>
    <x-ui.button :href="route('manage.income.create')" variant="secondary" size="sm" icon="plus" class="ml-auto">{{ __('Other income') }}</x-ui.button>
</div>
