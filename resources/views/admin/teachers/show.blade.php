@php
    use App\Enums\TeacherStatus;
    $money = fn ($v) => \App\Support\Money::lkr($v);
    $until = match ($site->status) {
        TeacherStatus::Trial => [__('Trial ends'), $site->trial_ends_on],
        TeacherStatus::Active => [__('Paid until'), $site->paid_until],
        TeacherStatus::Grace => [__('Locks on'), $site->grace_ends_on?->addDay()],
        default => [__('Locked since'), $site->locked_at],
    };
@endphp
<x-layouts.admin :title="$site->display_name" :subtitle="$site->slug.' · '.($site->isInstitute() ? __('Institute') : __('Tutor'))">
    <x-slot:actions>
        <x-ui.button :href="$site->url()" target="_blank" variant="secondary" size="sm" icon="external">{{ __('Open site') }}</x-ui.button>
    </x-slot:actions>

    <div class="grid gap-6 lg:grid-cols-[22rem_1fr]">
        <div class="space-y-6">
            <x-ui.card>
                <div class="flex items-center justify-between gap-3">
                    <x-ui.badge :color="$site->status->color()">{{ $site->status->label() }}</x-ui.badge>
                    @if ($site->isBlocked()) <x-ui.badge color="red">{{ __('Blocked') }}</x-ui.badge> @endif
                </div>
                @if ($site->isBlocked())
                    <p class="mt-3 rounded-xl bg-red-50 px-3 py-2 text-sm text-red-800 ring-1 ring-red-200">{{ $site->blocked_reason }}</p>
                @endif
                <dl class="mt-4 space-y-3 text-sm">
                    <div class="flex justify-between gap-4"><dt class="text-slate-500">{{ $until[0] }}</dt><dd class="font-medium text-slate-900">{{ $until[1]?->format('d M Y') ?? '—' }}</dd></div>
                    <div class="flex justify-between gap-4"><dt class="text-slate-500">{{ __('Active students') }}</dt><dd class="font-medium text-slate-900">{{ $quote['students'] }}</dd></div>
                    <div class="flex justify-between gap-4"><dt class="text-slate-500">{{ __('Tier') }}</dt><dd class="text-right font-medium text-slate-900">{{ $quote['tier'] }}</dd></div>
                    <div class="flex justify-between gap-4"><dt class="text-slate-500">{{ __('Monthly') }}</dt><dd class="font-medium text-slate-900">{{ $money($monthly['amount']) }}</dd></div>
                    <div class="flex justify-between gap-4"><dt class="text-slate-500">{{ __('Yearly') }}</dt><dd class="font-medium text-slate-900">{{ $money($yearly['amount']) }}</dd></div>
                    <div class="flex justify-between gap-4"><dt class="text-slate-500">{{ __('Pays') }}</dt><dd class="font-medium text-slate-900">{{ $site->billing_cycle === 'yearly' ? __('Yearly') : __('Monthly') }}</dd></div>
                    <div class="flex justify-between gap-4"><dt class="text-slate-500">{{ __('Owner') }}</dt><dd class="truncate text-right font-medium text-slate-900">{{ $site->owner?->name }}<span class="block text-xs font-normal text-slate-500">{{ $site->owner?->email }}</span></dd></div>
                    <div class="flex justify-between gap-4"><dt class="text-slate-500">{{ __('Terms') }}</dt>
                        <dd class="text-right font-medium text-slate-900">
                            @if ($site->terms_accepted_at)
                                {{ __('v:v, :date', ['v' => $site->terms_version, 'date' => $site->terms_accepted_at->timezone(config('nexora.display_timezone'))->format('d M Y H:i')]) }}
                                <span class="block text-xs font-normal text-slate-500">{{ $site->terms_accepted_ip }}</span>
                            @else
                                <span class="text-amber-700">{{ __('Not agreed yet') }}</span>
                            @endif
                        </dd>
                    </div>
                </dl>
            </x-ui.card>

            {{-- Paid --}}
            <x-ui.card :title="__('Mark as paid')">
                <form method="POST" action="{{ route('admin.teachers.paid', $site) }}" class="space-y-4" x-data="{ cycle: @js($site->billing_cycle ?: 'monthly'), m: @js($monthly['amount']), y: @js($yearly['amount']) }">
                    @csrf
                    <x-ui.select name="cycle" :label="__('For')" :options="['monthly' => __('1 month'), 'yearly' => __('1 year')]" :value="$site->billing_cycle ?: 'monthly'" x-model="cycle" />
                    <x-ui.input name="amount" type="number" min="0" step="1" :label="__('Amount paid (LKR)')" :value="$quote['amount']" x-bind:value="cycle === 'yearly' ? y : m" required />
                    <x-ui.input name="ref" :label="__('Reference (optional)')" :placeholder="__('e.g. BOC slip 123456')" />
                    <x-ui.input name="note" :label="__('Note (optional)')" />
                    <x-ui.button icon="check" block>{{ __('Mark as paid') }}</x-ui.button>
                </form>
            </x-ui.card>
        </div>

        <div class="space-y-6">
            <div class="grid gap-6 md:grid-cols-2">
                <x-ui.card :title="__('Trial')">
                    <form method="POST" action="{{ route('admin.teachers.trial', $site) }}" class="space-y-3">
                        @csrf @method('PUT')
                        <x-ui.input name="until" type="date" :label="__('Free until')" :value="$site->trial_ends_on?->toDateString()" required />
                        <div class="flex flex-wrap gap-2">
                            @foreach ([7, 14, 30] as $d)
                                <button type="button" class="rounded-lg px-2.5 py-1 text-xs font-medium text-slate-600 ring-1 ring-slate-200 hover:bg-slate-50"
                                    x-data x-on:click="$el.form.until.value = @js(now(config('nexora.display_timezone'))->addDays($d)->toDateString())">+{{ $d }} {{ __('days') }}</button>
                            @endforeach
                        </div>
                        <x-ui.button variant="secondary" block>{{ __('Extend trial') }}</x-ui.button>
                    </form>
                </x-ui.card>

                <x-ui.card :title="$site->isBlocked() ? __('Blocked') : __('Block')">
                    @if ($site->isBlocked())
                        <form method="POST" action="{{ route('admin.teachers.unblock', $site) }}" class="space-y-3">
                            @csrf @method('PUT')
                            <p class="text-sm text-slate-600">{{ __('Unblocking opens it again by its dates (paid / trial time left), or gives the grace days to pay.') }}</p>
                            <x-ui.button block>{{ __('Unblock') }}</x-ui.button>
                        </form>
                    @else
                        <form method="POST" action="{{ route('admin.teachers.block', $site) }}" class="space-y-3" onsubmit="return confirm(@js(__('Block this site now? Students and staff lose access at once. Nothing is deleted.')))">
                            @csrf @method('PUT')
                            <x-ui.input name="reason" :label="__('Reason (the owner sees it)')" :placeholder="__('e.g. Payment for March not received')" required />
                            <x-ui.button variant="danger" block>{{ __('Block now') }}</x-ui.button>
                        </form>
                    @endif
                </x-ui.card>
            </div>

            <x-ui.card :title="__('This site\'s plan')" :description="__('Leave the price empty to use the tiers. A discount is added to the yearly one.')">
                <form method="POST" action="{{ route('admin.teachers.plan', $site) }}" class="grid gap-4 sm:grid-cols-2">
                    @csrf @method('PUT')
                    <x-ui.select name="billing_cycle" :label="__('Pays')" :options="['monthly' => __('Monthly'), 'yearly' => __('Yearly')]" :value="$site->billing_cycle ?: 'monthly'" />
                    <x-ui.input name="price_override" type="number" min="0" :label="__('Special monthly price (LKR)')" :value="$site->price_override !== null ? (int) $site->price_override : null" :hint="__('Optional')" />
                    <x-ui.input name="discount_percent" type="number" min="0" max="100" :label="__('Discount %')" :value="$site->discount_percent" :hint="__('Optional')" />
                    <x-ui.input name="discount_until" type="date" :label="__('Discount until')" :value="$site->discount_until?->toDateString()" :hint="__('Empty: always')" />
                    <div class="sm:col-span-2"><x-ui.button variant="secondary" icon="check">{{ __('Save plan') }}</x-ui.button></div>
                </form>
            </x-ui.card>

            <x-ui.card :title="__('Bills')" :padding="false">
                @forelse ($invoices as $invoice)
                    <div class="flex flex-wrap items-center gap-3 border-b border-slate-100 px-5 py-3 text-sm last:border-0 sm:px-6">
                        <div class="min-w-0 flex-1">
                            <p class="font-medium text-slate-900">{{ $invoice->number }} · {{ $invoice->periodLabel() }}</p>
                            <p class="text-xs text-slate-500">{{ $invoice->cycle === 'yearly' ? __('Yearly') : __('Monthly') }} · {{ $invoice->tier_label }} · {{ __(':n students', ['n' => $invoice->students_count]) }}
                                @if ($invoice->discount_percent) · {{ $invoice->discount_percent }}% {{ __('off') }} @endif
                                @if ($invoice->paid_ref) · {{ $invoice->paid_ref }} @endif</p>
                        </div>
                        <span class="font-semibold tabular-nums text-slate-900">{{ $invoice->amountLabel() }}</span>
                        <x-ui.badge :color="match ($invoice->status) { 'paid' => 'green', 'void' => 'slate', default => 'amber' }">{{ match ($invoice->status) { 'paid' => __('Paid'), 'void' => __('Void'), default => __('Unpaid') } }}</x-ui.badge>
                    </div>
                @empty
                    <p class="px-6 py-6 text-center text-sm text-slate-500">{{ __('No bills yet. The first one is made when the trial ends.') }}</p>
                @endforelse
            </x-ui.card>

            <x-ui.card :title="__('History')" :padding="false">
                @forelse ($history as $log)
                    <div class="flex gap-3 border-b border-slate-100 px-5 py-2.5 text-sm last:border-0 sm:px-6">
                        <span class="w-36 shrink-0 text-xs text-slate-500">{{ $log->created_at->timezone(config('nexora.display_timezone'))->format('d M Y H:i') }}</span>
                        <span class="min-w-0 flex-1 text-slate-800">{{ str_replace(['billing.', 'terms.', '_'], ['', 'terms ', ' '], $log->action) }}
                            @if ($log->changes) <span class="text-xs text-slate-500">{{ collect($log->changes)->map(fn ($v, $k) => $k.': '.(is_scalar($v) ? $v : json_encode($v)))->implode(' · ') }}</span> @endif</span>
                        <span class="shrink-0 text-xs text-slate-500">{{ $log->user?->name ?? __('system') }}</span>
                    </div>
                @empty
                    <p class="px-6 py-6 text-center text-sm text-slate-500">{{ __('Nothing yet.') }}</p>
                @endforelse
            </x-ui.card>
        </div>
    </div>
</x-layouts.admin>
