<x-layouts.manage :title="__('Import from Nexora')" :subtitle="__('Tick the teachers who teach online. Each gets a login link; their physical classes and salary in Nexora do not change.')">
    <x-slot:actions>
        <form method="POST" action="{{ route('manage.nexora.update') }}">@csrf
            <x-ui.button variant="secondary" size="sm" icon="download">{{ __('Update from Nexora') }}</x-ui.button>
        </form>
    </x-slot:actions>

    @if ($error)
        <x-ui.card>
            <p class="rounded-xl bg-red-50 px-4 py-3 text-sm text-red-700 ring-1 ring-red-200">{{ $error }}</p>
            <x-ui.button :href="route('manage.settings.teachers').'#nexora'" variant="secondary" size="sm" class="mt-4">{{ __('Check the connection') }}</x-ui.button>
        </x-ui.card>
    @else
        @error('teachers') <p class="mb-4 rounded-xl bg-red-50 px-4 py-2.5 text-sm text-red-700 ring-1 ring-red-200">{{ $message }}</p> @enderror
        @error('nexora') <p class="mb-4 rounded-xl bg-red-50 px-4 py-2.5 text-sm text-red-700 ring-1 ring-red-200">{{ $message }}</p> @enderror
        <form method="POST" action="{{ route('manage.nexora.import') }}" x-data="{ n: 0, sync() { this.n = $root.querySelectorAll('input[name=\'teachers[]\']:checked').length } }" x-on:change="sync()">
            @csrf
            <x-ui.card :padding="false">
                @forelse ($rows as $r)
                    @php $can = in_array($r['state'], ['new', 'match'], true); @endphp
                    <label @class(['flex flex-wrap items-center gap-4 border-b border-slate-100 px-5 py-3.5 last:border-0 sm:px-6', 'cursor-pointer hover:bg-slate-50' => $can, 'opacity-70' => ! $can])>
                        <input type="checkbox" name="teachers[]" value="{{ $r['id'] }}" @disabled(! $can) class="size-4 rounded border-slate-300 text-accent-600 disabled:opacity-40">
                        <div class="min-w-0 flex-1">
                            <p class="flex flex-wrap items-center gap-2 text-sm font-medium text-slate-900">
                                {{ $r['name'] }}
                                @if ($r['custom_id']) <span class="text-xs font-normal text-slate-500">{{ $r['custom_id'] }}</span> @endif
                                @unless ($r['is_active']) <x-ui.badge color="amber">{{ __('Inactive in Nexora') }}</x-ui.badge> @endunless
                            </p>
                            <p class="truncate text-xs text-slate-500">
                                {{ $r['phone'] ? \App\Support\Phone::display($r['phone']) : __('no mobile') }}
                                @if ($r['subjects']) · {{ implode(', ', $r['subjects']) }} @endif
                            </p>
                            @if ($r['note']) <p class="mt-0.5 text-xs {{ $r['state'] === 'blocked' ? 'text-red-700' : 'text-slate-600' }}">{{ $r['note'] }}</p> @endif
                        </div>
                        @if ($r['state'] === 'new')
                            <input type="email" name="emails[{{ $r['id'] }}]" value="{{ old('emails.'.$r['id'], $r['email']) }}" placeholder="{{ __('Email for the login link') }}" maxlength="150"
                                   class="h-10 w-64 max-w-full rounded-xl border-0 px-3 text-sm ring-1 ring-slate-200 focus:ring-2 focus:ring-ink-500" x-on:click.stop>
                        @elseif ($r['state'] === 'linked')
                            <x-ui.badge color="green">{{ __('Online') }}</x-ui.badge>
                        @elseif ($r['state'] === 'match')
                            <x-ui.badge color="blue">{{ __('Will link') }}</x-ui.badge>
                        @endif
                    </label>
                @empty
                    <x-ui.empty-state icon="users" :title="__('Nexora has no teachers')" />
                @endforelse
            </x-ui.card>
            @if ($rows->whereIn('state', ['new', 'match'])->isNotEmpty())
                <div class="mt-4 flex items-center justify-end gap-3">
                    <span class="text-sm text-slate-600"><span x-text="n"></span> {{ __('ticked') }}</span>
                    <x-ui.button icon="check" x-bind:disabled="n === 0">{{ __('Bring online') }}</x-ui.button>
                </div>
            @endif
        </form>
    @endif
</x-layouts.manage>
