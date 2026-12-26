{{-- Saved / checked state of a set of Zoom keys. $owner: Teacher or User; $keys: ?ZoomCredentials --}}
<div class="mb-5 flex flex-wrap items-center gap-2 text-sm">
    @if (\App\Services\Zoom\ZoomKeys::has($owner))
        <x-ui.badge color="green">{{ __('Keys saved') }}</x-ui.badge>
        @if ($owner->zoom_checked_at)
            <span class="text-slate-500">{{ __('Checked :when', ['when' => $owner->zoom_checked_at->diffForHumans()]) }}</span>
        @else
            <span class="text-amber-700">{{ __('Not checked yet: press Test connection') }}</span>
        @endif
    @elseif ($keys?->fromEnv)
        <x-ui.badge color="amber">{{ __('Using .env keys (this computer only)') }}</x-ui.badge>
    @else
        <x-ui.badge>{{ __('No keys') }}</x-ui.badge>
    @endif
</div>
