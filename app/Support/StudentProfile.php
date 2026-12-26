<?php

namespace App\Support;

use App\Models\Student;
use Illuminate\Http\Request;

/**
 * The profile fields of a student, filled by the student (My profile) or
 * by staff who may see contacts (Students page). Mobile and email are not
 * here: they are changed with a code (see ChangeContact).
 */
final class StudentProfile
{
    public const RELATIONS = ['mother', 'father', 'guardian'];

    public const DISTRICTS = [
        'Ampara', 'Anuradhapura', 'Badulla', 'Batticaloa', 'Colombo', 'Galle', 'Gampaha', 'Hambantota', 'Jaffna',
        'Kalutara', 'Kandy', 'Kegalle', 'Kilinochchi', 'Kurunegala', 'Mannar', 'Matale', 'Matara', 'Monaragala',
        'Mullaitivu', 'Nuwara Eliya', 'Polonnaruwa', 'Puttalam', 'Ratnapura', 'Trincomalee', 'Vavuniya',
    ];

    /**
     * @return array<string, string>
     */
    public static function relationLabels(): array
    {
        return ['mother' => __('Mother'), 'father' => __('Father'), 'guardian' => __('Guardian')];
    }

    /**
     * Phone numbers to +94..., NIC upper-case, before validation.
     *
     * @return array<string, mixed>
     */
    public static function prepare(Request $request): array
    {
        $phone = fn (string $key) => blank($request->input($key)) ? null : (Phone::normalize($request->input($key)) ?? $request->input($key));

        // Only fields that were sent: a field not on the form stays as it is.
        return array_filter([
            'whatsapp' => $request->has('whatsapp') ? $phone('whatsapp') : false,
            'guardian_phone' => $request->has('guardian_phone') ? $phone('guardian_phone') : false,
            'nic' => $request->has('nic') ? (blank($request->input('nic')) ? null : strtoupper(preg_replace('/\s+/', '', (string) $request->input('nic')))) : false,
        ], fn ($v) => $v !== false);
    }

    /**
     * @return array<string, mixed>
     */
    public static function rules(): array
    {
        return [
            'date_of_birth' => ['nullable', 'date', 'before:today', 'after:1940-01-01'],
            // Old (9 digits + V/X) or new (12 digits) Sri Lankan NIC.
            'nic' => ['nullable', 'regex:/^(\d{9}[VX]|\d{12})$/'],
            'address' => ['nullable', 'string', 'max:300'],
            'district' => ['nullable', 'in:'.implode(',', self::DISTRICTS)],
            'whatsapp' => ['nullable', 'regex:/^\+94\d{9}$/'],
            'school' => ['nullable', 'string', 'max:150'],
            'grade' => ['nullable', 'string', 'max:30'],
            'guardian_name' => ['nullable', 'string', 'max:100'],
            'guardian_relation' => ['nullable', 'in:'.implode(',', self::RELATIONS)],
            'guardian_phone' => ['nullable', 'regex:/^\+94\d{9}$/'],
            'photo' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:4096', 'dimensions:min_width=128,min_height=128'],
            'remove_photo' => ['nullable', 'boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public static function messages(): array
    {
        return [
            'nic.regex' => __('Enter the NIC like 200512345678 or 051234567V.'),
            'whatsapp.regex' => __('Enter a valid mobile number, e.g. 077 123 4567.'),
            'guardian_phone.regex' => __('Enter a valid mobile number, e.g. 077 123 4567.'),
            'date_of_birth.before' => __('Enter a date of birth in the past.'),
            'photo.dimensions' => __('The photo must be at least 128 × 128 pixels.'),
        ];
    }

    /**
     * @param  array<string, mixed>  $data  validated
     */
    public static function save(Student $student, array $data): void
    {
        $student->update(collect($data)->only([
            'date_of_birth', 'nic', 'address', 'district', 'whatsapp', 'school', 'grade', 'guardian_name', 'guardian_relation', 'guardian_phone',
        ])->map(fn ($v) => $v === '' ? null : $v)->all());
    }
}
