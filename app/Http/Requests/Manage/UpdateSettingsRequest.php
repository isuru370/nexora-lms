<?php

namespace App\Http\Requests\Manage;

use App\Enums\Role;
use App\Support\Phone;
use App\Support\Theme;
use Illuminate\Foundation\Http\FormRequest;

class UpdateSettingsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->hasRole(Role::Teacher) ?? false;
    }

    protected function prepareForValidation(): void
    {
        $whatsapp = $this->input('whatsapp');

        $this->merge([
            'whatsapp' => blank($whatsapp) ? null : (Phone::normalize($whatsapp) ?? $whatsapp),
            'brand_color' => blank($this->input('brand_color')) ? null : strtolower((string) $this->input('brand_color')),
            'sidebar_color' => blank($this->input('sidebar_color')) ? null : strtolower((string) $this->input('sidebar_color')),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            // Each settings page sends only its own fields.
            'display_name' => ['sometimes', 'required', 'string', 'max:100'],
            'subject_line' => ['nullable', 'string', 'max:150'],
            'bio' => ['nullable', 'string', 'max:300'],
            'whatsapp' => ['nullable', 'string', 'regex:/^\+94\d{9}$/'],
            // White text sits on both colours: they must be dark enough to read.
            'brand_color' => ['nullable', 'regex:/^#[0-9a-f]{6}$/', $this->readable(3.0)],
            'sidebar_color' => ['nullable', 'regex:/^#[0-9a-f]{6}$/', $this->readable(7.0)],
            'photo' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048', 'dimensions:min_width=128,min_height=128'],
            'logo' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048', 'dimensions:min_width=64,min_height=64'],
            'remove_photo' => ['nullable', 'boolean'],
            'remove_logo' => ['nullable', 'boolean'],
            'banner' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:4096', 'dimensions:min_width=800,min_height=200'],
            'remove_banner' => ['nullable', 'boolean'],
            'banner_link' => ['nullable', 'url:https,http', 'max:255'],
        ];
    }

    private function readable(float $min): \Closure
    {
        return function (string $attribute, mixed $value, \Closure $fail) use ($min) {
            if (is_string($value) && preg_match('/^#[0-9a-f]{6}$/', $value) && Theme::contrastWithWhite($value) < $min) {
                $fail(__('This colour is too light: white text on it is hard to read. Pick a darker one.'));
            }
        };
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'whatsapp.regex' => __('Enter a valid mobile number, e.g. 077 123 4567.'),
            'brand_color.regex' => __('Pick a colour.'),
            'sidebar_color.regex' => __('Pick a colour.'),
            'photo.dimensions' => __('The photo must be at least 128 × 128 pixels.'),
            'logo.dimensions' => __('The logo must be at least 64 × 64 pixels.'),
            'banner.dimensions' => __('The banner must be at least 800 × 200 pixels (1600 × 500 is best).'),
        ];
    }
}
