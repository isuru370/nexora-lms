@php $keys = \App\Services\Zoom\ZoomCredentials::forUser($member); @endphp
<x-layouts.manage :title="__('My Zoom')">
    <div class="mx-auto max-w-3xl space-y-6">
        <x-ui.card :title="__('Your own Zoom account')"
            :description="__('Your institute lets each teacher use their own Zoom account. Add your Zoom app keys here, and the meetings of your classes are made automatically on your account: 14 days before each class, and changes or deletes them when a day changes.')">
            @error('zoom')
                <div class="mb-4 flex items-center gap-2 rounded-xl bg-red-50 px-4 py-3 text-sm text-red-700 ring-1 ring-red-200"><x-ui.icon name="alert" class="size-5 shrink-0" /> {{ $message }}</div>
            @enderror

            <div class="mb-5 rounded-xl bg-slate-50 px-4 py-3 text-sm text-slate-600 ring-1 ring-slate-200/70">
                @if ($keys)
                    {{ __('New meetings of your classes are made on your Zoom account.') }}
                @elseif ($siteHasKeys)
                    {{ __('No keys yet: your class meetings are made on the institute\'s Zoom account.') }}
                @else
                    {{ __('No keys yet: paste a Zoom link when you make a schedule or a day.') }}
                @endif
            </div>

            @include('manage.zoom._status', ['owner' => $member, 'keys' => $keys])

            <form method="POST" action="{{ route('manage.my-zoom.update') }}" class="space-y-5" autocomplete="off">
                @csrf
                @method('PUT')
                @include('manage.zoom._keys', ['owner' => $member])
                <div class="flex flex-wrap gap-2">
                    <x-ui.button icon="check">{{ __('Save') }}</x-ui.button>
                    @if ($keys)
                        <x-ui.button type="submit" name="remove" value="1" variant="ghost" onclick="return confirm(@js(__('Remove your Zoom keys?')))">{{ __('Remove keys') }}</x-ui.button>
                    @endif
                </div>
            </form>

            @if ($keys)
                <form method="POST" action="{{ route('manage.my-zoom.test') }}" class="mt-4 border-t border-slate-100 pt-4">
                    @csrf
                    <x-ui.button variant="secondary" icon="video">{{ __('Test connection') }}</x-ui.button>
                </form>
            @endif
        </x-ui.card>
    </div>
</x-layouts.manage>
