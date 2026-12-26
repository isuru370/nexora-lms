<?php

namespace App\Http\Requests\Manage;

use App\Enums\Role;
use App\Models\User;
use App\Support\Phone;
use App\Support\TeacherProfile;
use App\Tenancy\CurrentTeacher;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Add or edit a teacher / assistant of this site (owner only).
 */
class StaffRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->isOwner() ?? false;
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'email' => strtolower(trim((string) $this->input('email'))),
            'phone' => Phone::normalize($this->input('phone')) ?? $this->input('phone'),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $siteId = app(CurrentTeacher::class)->id();
        /** @var User|null $editing */
        $editing = $this->route('staff');

        $unique = fn (string $column) => Rule::unique('users', $column)
            ->where('teacher_id', $siteId)
            ->whereIn('role', Role::panelValues()) // students may share a parent's number
            ->whereNull('deleted_at')
            ->ignore($editing?->getKey());

        return [
            'role' => $editing ? ['prohibited'] : ['required', Rule::in($this->allowedRoles())],
            'name' => ['required', 'string', 'max:100'],
            'phone' => ['required', 'string', 'regex:/^\+94\d{9}$/', $unique('phone')],
            'email' => ['required', 'email', 'max:150', $unique('email')],
            'subject_line' => ['nullable', 'string', 'max:150'],
            'bio' => ['nullable', 'string', 'max:300'],
            'zoom_email' => ['nullable', 'email', 'max:150'],
            'photo' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048', 'dimensions:min_width=128,min_height=128'],
            'remove_photo' => ['nullable', 'boolean'],
            ...TeacherProfile::rules(),
            'show_on_site' => ['nullable', 'boolean'],
            'permissions' => ['nullable', 'array'],
            'permissions.*' => ['boolean'],
        ];
    }

    /**
     * @return array<string, bool>
     */
    public function permissions(): array
    {
        $given = (array) $this->input('permissions', []);

        return collect(User::PERMISSIONS)
            ->mapWithKeys(fn (string $key) => [$key => filter_var($given[$key] ?? false, FILTER_VALIDATE_BOOL)])
            ->all();
    }

    /**
     * Teacher sites have assistants only; institutes have teachers too.
     *
     * @return list<string>
     */
    private function allowedRoles(): array
    {
        return app(CurrentTeacher::class)->require()->isInstitute()
            ? [Role::Instructor->value, Role::Assistant->value]
            : [Role::Assistant->value];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'phone.regex' => __('Enter a valid mobile number, e.g. 077 123 4567.'),
            'phone.unique' => __('This mobile number is already used on this site.'),
            'email.unique' => __('This email is already used on this site.'),
            'photo.dimensions' => __('The photo must be at least 128 × 128 pixels.'),
            ...TeacherProfile::messages(),
        ];
    }
}
