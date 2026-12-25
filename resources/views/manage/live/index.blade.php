<x-layouts.manage :title="__('Live classes')">
    <div class="grid gap-6 lg:grid-cols-2">
        <x-ui.card :title="__('Coming up')" :description="__('The next class days of your classes. Open a class to make a schedule.')" :padding="false">
            @forelse ($upcoming as $session)
                @include('manage.live._row', ['session' => $session, 'showClass' => true])
            @empty
                <x-ui.empty-state icon="video" :title="__('No live classes scheduled')"
                    :description="__('Open Classes & lessons, pick a class, then Live classes → New schedule.')" />
            @endforelse
        </x-ui.card>

        <x-ui.card :title="__('Recordings to add')" :description="__('Finished classes with no recording yet.')" :padding="false">
            @forelse ($needRecording as $session)
                @include('manage.live._row', ['session' => $session, 'showClass' => true])
            @empty
                <x-ui.empty-state icon="check-circle" :title="__('All caught up')" />
            @endforelse
        </x-ui.card>
    </div>
</x-layouts.manage>
