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
</x-layouts.manage>
