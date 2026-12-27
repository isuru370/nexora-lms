@php $accounts = old('accounts', $teacher->bank_accounts ?: [['bank' => '', 'branch' => '', 'name' => '', 'number' => '']]); @endphp
<x-layouts.manage :title="__('Settings')">
    @include('manage.settings._tabs', ['active' => 'payments'])

    <form method="POST" action="{{ route('manage.settings.payments.update') }}" class="mx-auto max-w-3xl space-y-6" x-data="{ accounts: @js(array_values($accounts)) }">
        @csrf
        @method('PUT')
        <x-ui.card :title="__('Bank accounts')" :description="__('Students pay the class fee into one of these and send a photo of the slip. Up to 2 accounts.')">
            <div class="space-y-5">
                <template x-for="(a, i) in accounts" :key="i">
                    <div class="rounded-2xl p-4 ring-1 ring-slate-200">
                        <div class="mb-3 flex items-center justify-between">
                            <p class="text-sm font-semibold text-slate-900" x-text="@js(__('Account')) + ' ' + (i + 1)"></p>
                            <button type="button" x-show="accounts.length > 1" x-on:click="accounts.splice(i, 1)" class="text-xs font-medium text-slate-500 hover:text-red-600">{{ __('Remove') }}</button>
                        </div>
                        <div class="grid gap-4 sm:grid-cols-2">
                            @foreach (['bank' => [__('Bank'), __('e.g. Bank of Ceylon')], 'branch' => [__('Branch'), __('e.g. Kandy')], 'name' => [__('Account name'), __('e.g. Savidya Institute')], 'number' => [__('Account number'), '0001234567']] as $field => [$label, $ph])
                                <label class="block">
                                    <span class="text-sm font-medium text-slate-700">{{ $label }}</span>
                                    <input type="text" x-bind:name="`accounts[${i}][{{ $field }}]`" x-model="a.{{ $field }}" placeholder="{{ $ph }}"
                                        class="mt-1.5 h-11 w-full rounded-xl border-0 px-3.5 text-[15px] ring-1 ring-slate-200 focus:ring-2 focus:ring-ink-500">
                                </label>
                            @endforeach
                        </div>
                    </div>
                </template>
                <x-ui.button type="button" variant="secondary" size="sm" icon="plus" x-show="accounts.length < 2" x-on:click="accounts.push({ bank: '', branch: '', name: '', number: '' })">{{ __('Add another account') }}</x-ui.button>
                <x-ui.textarea name="payment_note" :label="__('Note for students (optional)')" :value="$teacher->payment_note" :max="300" rows="2"
                    :placeholder="__('e.g. Write your student number as the reference. Slips are checked within a day.')" />
            </div>
        </x-ui.card>
        <div class="flex justify-end"><x-ui.button icon="check">{{ __('Save') }}</x-ui.button></div>
    </form>
</x-layouts.manage>
