{{-- The owner agrees to the terms and the pricing. $pricing: PlatformSetting::pricing() --}}
<div class="space-y-3 rounded-2xl bg-slate-50 p-4 ring-1 ring-slate-200">
    <p class="text-sm font-semibold text-slate-900">{{ __('Pricing') }}</p>
    @include('partials.pricing-table', ['pricing' => $pricing])
    <label class="flex items-start gap-3 text-sm text-slate-700">
        <input type="checkbox" name="agree" value="1" @checked(old('agree')) required class="mt-0.5 size-4 rounded border-slate-300 text-accent-600 focus:ring-accent-500">
        <span>{!! __('I agree to the :terms and the pricing above.', ['terms' => '<a href="'.e(\App\Support\Domains::centralUrl('terms')).'" target="_blank" class="font-semibold text-accent-700 underline">'.e(__('Terms of service')).'</a>']) !!}</span>
    </label>
    @error('agree') <p class="text-sm text-red-600">{{ $message }}</p> @enderror
</div>
