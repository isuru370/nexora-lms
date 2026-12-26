{{-- Profile fields (not mobile / email). $student: Student. Used by the student and by staff. --}}
@php $districts = collect(\App\Support\StudentProfile::DISTRICTS)->mapWithKeys(fn ($d) => [$d => $d])->all(); @endphp
<div class="space-y-6">
    <div>
        <p class="text-sm font-semibold text-slate-900">{{ __('About me') }}</p>
        <div class="mt-3 grid gap-5 sm:grid-cols-2">
            <x-ui.input name="date_of_birth" type="date" :label="__('Date of birth')" :value="$student->date_of_birth?->toDateString()" />
            <x-ui.input name="nic" :label="__('NIC (if you have one)')" :value="$student->nic" placeholder="200512345678" autocomplete="off" />
        </div>
    </div>

    <div class="border-t border-slate-100 pt-6">
        <p class="text-sm font-semibold text-slate-900">{{ __('Contact') }}</p>
        <div class="mt-3 space-y-5">
            <x-ui.input name="whatsapp" type="tel" inputmode="tel" :label="__('WhatsApp number')" :value="\App\Support\Phone::display($student->whatsapp)" placeholder="077 123 4567"
                :hint="__('Only if it is not your mobile number.')" class="max-w-sm" />
            <x-ui.textarea name="address" :label="__('Address')" :value="$student->address" :max="300" rows="2" />
            <x-ui.select name="district" :label="__('District')" :options="$districts" :value="$student->district" :placeholder="__('Pick your district')" class="max-w-sm" />
        </div>
    </div>

    <div class="border-t border-slate-100 pt-6">
        <p class="text-sm font-semibold text-slate-900">{{ __('School') }}</p>
        <div class="mt-3 grid gap-5 sm:grid-cols-2">
            <x-ui.input name="school" :label="__('School')" :value="$student->school" :placeholder="__('e.g. Royal College, Colombo')" />
            <x-ui.input name="grade" :label="__('Grade / batch')" :value="$student->grade" :placeholder="__('e.g. 2027 A/L')" />
        </div>
    </div>

    <div class="border-t border-slate-100 pt-6">
        <p class="text-sm font-semibold text-slate-900">{{ __('Parent / guardian') }}</p>
        <div class="mt-3 grid gap-5 sm:grid-cols-3">
            <x-ui.input name="guardian_name" :label="__('Name')" :value="$student->guardian_name" class="sm:col-span-2" />
            <x-ui.select name="guardian_relation" :label="__('Who')" :options="\App\Support\StudentProfile::relationLabels()" :value="$student->guardian_relation" :placeholder="__('Pick')" />
            <x-ui.input name="guardian_phone" type="tel" inputmode="tel" :label="__('Phone number')" :value="\App\Support\Phone::display($student->guardian_phone)" placeholder="077 123 4567" class="sm:col-span-2" />
        </div>
    </div>
</div>
