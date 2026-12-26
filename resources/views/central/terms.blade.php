<x-layouts.base :title="__('Terms of service')" class="bg-slate-50">
    <main class="mx-auto max-w-3xl px-5 py-12 sm:px-8">
        <x-ui.logo />
        <h1 class="mt-8 text-3xl font-semibold tracking-tight text-slate-900">{{ __('Terms of service') }}</h1>
        @if ($terms['version'])
            <p class="mt-1 text-sm text-slate-500">{{ __('Version :v', ['v' => $terms['version']]) }} @if ($terms['published_at']) · {{ \Carbon\Carbon::parse($terms['published_at'])->format('d M Y') }} @endif</p>
        @endif

        <section class="mt-8 rounded-2xl bg-white p-6 shadow-card ring-1 ring-slate-200/70">
            <h2 class="text-lg font-semibold text-slate-900">{{ __('Pricing') }}</h2>
            <div class="mt-4">@include('partials.pricing-table', ['pricing' => $pricing])</div>
        </section>

        <section class="mt-6 rounded-2xl bg-white p-6 shadow-card ring-1 ring-slate-200/70">
            <div class="whitespace-pre-line text-[15px] leading-relaxed text-slate-700">{{ $terms['text'] ?: __('The terms are being written.') }}</div>
        </section>
    </main>
</x-layouts.base>
