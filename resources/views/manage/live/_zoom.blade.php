{{-- Zoom fields, for a schedule or one day. --}}
<x-ui.card :title="__('Zoom')" :description="__('Paste the meeting link. Students never see it: the Join button sends them, only when allowed.')">
    <div class="space-y-5">
        <x-ui.input name="zoom_join_url" type="url" :label="__('Zoom link')" :value="$model->zoom_join_url" placeholder="https://us06web.zoom.us/j/..." />
        <div class="grid gap-5 sm:grid-cols-2">
            <x-ui.input name="zoom_meeting_id" :label="__('Meeting ID')" :value="$model->zoom_meeting_id" :hint="__('Optional')" />
            <x-ui.input name="zoom_passcode" :label="__('Passcode')" :value="$model->zoom_passcode" :hint="__('Optional')" />
        </div>
    </div>
</x-ui.card>
