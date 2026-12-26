<x-layouts.admin :title="__('Pricing & terms')">
    <div class="mx-auto max-w-3xl space-y-6">
        <form method="POST" action="{{ route('admin.settings.pricing') }}" x-data="{ tiers: @js(old('tiers', $pricing['tiers'])) }">
            @csrf
            @method('PUT')
            <x-ui.card :title="__('Pricing')" :description="__('The monthly price by number of active students. New bills use what is here; bills already made stay as they were.')">
                <div class="space-y-5">
                    <div>
                        <div class="grid grid-cols-[1fr_1fr_auto] gap-3 text-xs font-semibold uppercase tracking-wide text-slate-500">
                            <span>{{ __('From (active students)') }}</span><span>{{ __('Monthly price (LKR)') }}</span><span></span>
                        </div>
                        <template x-for="(tier, i) in tiers" :key="i">
                            <div class="mt-2 grid grid-cols-[1fr_1fr_auto] gap-3">
                                <input type="number" min="0" x-bind:name="`tiers[${i}][from]`" x-model="tier.from" required class="h-11 rounded-xl border-0 px-3.5 ring-1 ring-slate-200 focus:ring-2 focus:ring-ink-500">
                                <input type="number" min="0" step="1" x-bind:name="`tiers[${i}][price]`" x-model="tier.price" required class="h-11 rounded-xl border-0 px-3.5 ring-1 ring-slate-200 focus:ring-2 focus:ring-ink-500">
                                <button type="button" x-on:click="tiers.splice(i, 1)" x-show="tiers.length > 1" class="grid size-11 place-items-center rounded-xl text-slate-400 hover:bg-slate-100 hover:text-red-600" title="{{ __('Remove') }}"><x-ui.icon name="x" class="size-4" /></button>
                            </div>
                        </template>
                        @error('tiers.*.from') <p class="mt-2 text-sm text-red-600">{{ $message }}</p> @enderror
                        <x-ui.button type="button" variant="secondary" size="sm" icon="plus" class="mt-3" x-on:click="tiers.push({ from: '', price: '' })">{{ __('Add a tier') }}</x-ui.button>
                        <p class="mt-2 text-xs text-slate-500">{{ __('E.g. from 1 → 2,900; from 100 → 4,900; from 500 → 6,900; from 1000 → 9,900. Each tier lasts until the next one starts.') }}</p>
                    </div>

                    <div class="grid gap-5 border-t border-slate-100 pt-5 sm:grid-cols-3">
                        <x-ui.input name="yearly_discount" type="number" min="0" max="100" :label="__('Yearly discount %')" :value="$pricing['yearly_discount']" required />
                        <x-ui.input name="trial_days" type="number" min="0" max="365" :label="__('Free trial (days)')" :value="$pricing['trial_days']" :hint="__('For new sites.')" required />
                        <x-ui.input name="grace_days" type="number" min="0" max="60" :label="__('Grace (days)')" :value="$pricing['grace_days']" :hint="__('After it ends, before the lock.')" required />
                    </div>

                    <x-ui.textarea name="bank_details" :label="__('How to pay (shown to owners)')" :value="$pricing['bank_details']" :max="1000" rows="4"
                        :placeholder="__('Bank: …  Account name: …  Account number: …  Branch: …  Send the slip on WhatsApp to …')" />
                    <x-ui.button icon="check">{{ __('Save pricing') }}</x-ui.button>
                </div>
            </x-ui.card>
        </form>

        <x-ui.card :title="__('What owners see')">
            @include('partials.pricing-table', ['pricing' => $pricing])
        </x-ui.card>

        <form id="terms" method="POST" action="{{ route('admin.settings.terms') }}" class="scroll-mt-24">
            @csrf
            @method('PUT')
            <x-ui.card :title="__('Terms of service')"
                :description="$terms['version'] ? __('Version :v. Every tutor or institute owner agrees to it before using the system.', ['v' => $terms['version']]) : __('Not published yet: owners are not asked to agree.')">
                <div class="space-y-4">
                    <x-ui.textarea name="text" :label="__('Text')" :value="$terms['text'] ?: file_get_contents(resource_path('terms/draft.txt'))" :max="30000" rows="18" required
                        :hint="$terms['text'] ? null : __('This is a starting draft. Change it to fit your business, then publish.')" />
                    @if ($terms['version'])
                        <label class="flex items-start gap-3 rounded-xl bg-amber-50 p-3 text-sm text-amber-900 ring-1 ring-amber-200">
                            <input type="checkbox" name="publish" value="1" class="mt-0.5 size-4 rounded border-slate-300 text-accent-600">
                            <span>{{ __('Publish as a new version (:v). Every owner must agree again at their next visit. Leave off for small fixes.', ['v' => $terms['version'] + 1]) }}</span>
                        </label>
                    @endif
                    <div class="flex flex-wrap gap-2">
                        <x-ui.button icon="check">{{ $terms['version'] ? __('Save terms') : __('Publish terms') }}</x-ui.button>
                        <x-ui.button :href="route('central.terms')" target="_blank" variant="secondary" icon="external">{{ __('View the public page') }}</x-ui.button>
                    </div>
                    <p class="text-xs text-slate-500">{{ __('This is not legal advice. Have a lawyer read the terms before customers agree to them.') }}</p>
                </div>
            </x-ui.card>
        </form>
    </div>
</x-layouts.admin>
