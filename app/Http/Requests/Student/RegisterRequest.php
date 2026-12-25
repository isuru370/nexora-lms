<?php

namespace App\Http\Requests\Student;

use App\Support\Phone;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rules\Password;

/**
 * Step 1 of registration. A mobile (and email) may already belong to a
 * brother or sister on this site: that is allowed.
 */
class RegisterRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $email = trim((string) $this->input('email'));

        $this->merge([
            'phone' => Phone::normalize($this->input('phone')) ?? $this->input('phone'),
            'email' => $email === '' ? null : mb_strtolower($email),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:100'],
            'phone' => ['required', 'string', 'regex:/^\+94\d{9}$/'],
            'email' => ['nullable', 'email', 'max:150'],
            'school' => ['nullable', 'string', 'max:150'],
            'grade' => ['nullable', 'string', 'max:30'],
            'password' => ['required', 'confirmed', Password::min(8)],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'phone.regex' => __('Enter a valid mobile number, e.g. 077 123 4567.'),
        ];
    }
}
