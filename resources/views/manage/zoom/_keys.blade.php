{{-- The four Zoom key fields. $owner: Teacher or User. --}}
@php $saved = \App\Services\Zoom\ZoomKeys::has($owner); @endphp
<div class="space-y-5">
    <div class="grid gap-5 sm:grid-cols-3">
        <x-ui.input name="zoom_account_id" :label="__('Account ID')" :placeholder="$saved ? '••••••••' : null" autocomplete="off" />
        <x-ui.input name="zoom_client_id" :label="__('Client ID')" :placeholder="$saved ? '••••••••' : null" autocomplete="off" />
        <x-ui.input name="zoom_client_secret" type="password" :label="__('Client Secret')" :placeholder="$saved ? '••••••••' : null" autocomplete="new-password" />
    </div>
    <x-ui.input name="zoom_webhook_secret" type="password" :label="__('Secret Token (for event notifications)')" :placeholder="$owner->zoom_webhook_secret ? '••••••••' : null" autocomplete="new-password"
        :hint="__('Optional. From the app\'s Features page. Event notification URL: :url (event: Meeting has ended).', ['url' => route('tenant.zoom.webhook')])" />
    <details class="rounded-xl bg-slate-50 px-4 py-3 text-sm text-slate-600 ring-1 ring-slate-200/70">
        <summary class="cursor-pointer font-medium text-slate-800">{{ __('Where do I get these?') }}</summary>
        <ol class="mt-2 list-decimal space-y-1 pl-5">
            <li>{{ __('Sign in at marketplace.zoom.us with the Zoom account → Develop → Build App → Server-to-Server OAuth app.') }}</li>
            <li>{{ __('Copy Account ID, Client ID and Client Secret from App Credentials.') }}</li>
            <li>{{ __('Scopes: meeting:write:meeting:admin, meeting:update:meeting:admin, meeting:delete:meeting:admin, meeting:read:meeting:admin, meeting:read:list_past_participants:admin, user:read:user:admin.') }}</li>
            <li>{{ __('Activate the app, paste the keys here, Save, then Test connection.') }}</li>
        </ol>
    </details>
    <p class="text-xs text-slate-500">{{ __('Keys are stored encrypted and never shown again. Leave a field empty to keep the saved key.') }}</p>
</div>
