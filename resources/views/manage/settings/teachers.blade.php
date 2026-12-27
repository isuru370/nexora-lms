<x-layouts.manage :title="__('Settings')">
    @include('manage.settings._tabs', ['active' => 'teachers'])

    <form method="POST" action="{{ route('manage.settings.teachers.update') }}" class="mx-auto max-w-3xl space-y-6">
        @csrf
        @method('PUT')
        <x-ui.card :title="__('What your teachers can see')" :description="__('These apply to every teacher of the institute.')">
            <div class="space-y-5">
                <x-ui.toggle name="see_payments" :checked="$teacher->teacherSetting('see_payments')"
                    :label="__('Teachers see the payments of their classes')"
                    :hint="__('Approved, rejected and waiting, for their own classes only. They cannot approve, reject or take cash, and never see the slip or other teachers\' classes on it.')" />
                <x-ui.toggle name="see_earnings" :checked="$teacher->teacherSetting('see_earnings')"
                    :label="__('Teachers see their earnings')"
                    :hint="__('A My earnings page: their part of each class, month by month, and whether it was paid to them. Nothing about other teachers or the institute\'s income.')" />
            </div>
        </x-ui.card>
        <div class="flex justify-end"><x-ui.button icon="check">{{ __('Save') }}</x-ui.button></div>
    </form>

    {{-- Nexora (physical classes) --}}
    <div id="nexora" class="mx-auto mt-6 max-w-3xl">
        <x-ui.card :title="__('Nexora connection')" :description="__('If your physical classes run on Nexora: bring its teachers online here. Nexora does not change, and online income is not added to physical salaries.')">
            @error('nexora') <p class="mb-4 rounded-xl bg-red-50 px-4 py-2.5 text-sm text-red-700 ring-1 ring-red-200">{{ $message }}</p> @enderror
            <form method="POST" action="{{ route('manage.nexora.save') }}" class="space-y-4">
                @csrf @method('PUT')
                <x-ui.input name="nexora_url" type="url" :label="__('Nexora link')" :value="$teacher->nexora_url" placeholder="https://savidya.nexorait.lk"
                    :hint="__('The address you open Nexora at.')" required />
                <x-ui.input name="nexora_key" type="password" :label="__('Key')" autocomplete="off"
                    :placeholder="$teacher->nexora_key ? __('Saved. Type a new one to change it.') : ''"
                    :hint="__('The same secret as NEXORA_LMS_KEY on the Nexora server, where the \'lms\' feature must be on.')" :required="! $teacher->nexora_key" />
                <div class="flex flex-wrap gap-2">
                    <x-ui.button icon="check" size="sm">{{ __('Save') }}</x-ui.button>
                    @if ($teacher->nexora_url && $teacher->nexora_key)
                        <x-ui.button type="submit" form="nexora-test" variant="secondary" size="sm" icon="link">{{ __('Test') }}</x-ui.button>
                        <x-ui.button :href="route('manage.nexora.index')" variant="secondary" size="sm" icon="users">{{ __('Import teachers') }}</x-ui.button>
                        <x-ui.button type="submit" form="nexora-off" variant="ghost" size="sm" class="ml-auto text-red-600">{{ __('Disconnect') }}</x-ui.button>
                    @endif
                </div>
            </form>
            <form id="nexora-test" method="POST" action="{{ route('manage.nexora.test') }}" class="hidden">@csrf</form>
            <form id="nexora-off" method="POST" action="{{ route('manage.nexora.disconnect') }}" class="hidden">@csrf @method('DELETE')</form>
        </x-ui.card>
    </div>
</x-layouts.manage>
