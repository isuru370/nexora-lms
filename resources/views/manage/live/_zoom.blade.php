{{-- Zoom fields, for a schedule or one day. --}}
@php $auto = app(\App\Services\Zoom\ZoomSync::class)->canUse(app(\App\Tenancy\CurrentTeacher::class)->require()); @endphp
<x-ui.card :title="__('Zoom')" :description="$auto
    ? __('Leave empty: NexoraLMS makes the Zoom meeting :days days before each class. Paste a link only to use your own meeting.', ['days' => config('nexora.zoom.days_ahead')])
    : __('Paste the meeting link. Students never see it: the Join button sends them, only when allowed.')">
    <div class="space-y-5">
        <x-ui.input name="zoom_join_url" type="url" autocomplete="off" :label="__('Zoom link')" :value="$model->zoom_join_url" placeholder="https://us06web.zoom.us/j/..." />
        <div class="grid gap-5 sm:grid-cols-2">
            <x-ui.input name="zoom_meeting_id" autocomplete="off" :label="__('Meeting ID')" :value="$model->zoom_meeting_id" :hint="__('Optional')" />
            <x-ui.input name="zoom_passcode" autocomplete="off" :label="__('Passcode')" :value="$model->zoom_passcode" :hint="__('Optional')" />
        </div>
    </div>
</x-ui.card>
