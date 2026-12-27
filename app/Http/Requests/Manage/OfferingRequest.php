<?php

namespace App\Http\Requests\Manage;

use App\Enums\OfferingType;
use App\Enums\OldLessonsAccess;
use App\Enums\Role;
use App\Models\Offering;
use App\Tenancy\CurrentTeacher;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class OfferingRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // route middleware checks role + permission
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'fee' => str_replace([',', ' '], '', (string) $this->input('fee')),
            'fees' => collect((array) $this->input('fees', []))
                ->map(fn ($row) => [...(array) $row, 'amount' => str_replace([',', ' '], '', (string) ($row['amount'] ?? ''))])
                ->values()->all(),
            'access_days' => blank($this->input('access_days')) ? null : $this->input('access_days'),
            'delivery' => $this->input('delivery', $this->route('offering')?->delivery ?? 'recorded'),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $creating = $this->route('offering') === null;
        // A new live class may bring its first schedule with it.
        $schedule = $creating && $this->input('delivery') === 'live' && $this->boolean('add_schedule')
            ? [
                'schedule' => ['required', 'array'],
                'schedule.starts_on' => ['required', 'date'],
                'schedule.ends_on' => ['required', 'date'],
                'schedule.weekdays' => ['required', 'array', 'min:1'],
                'schedule.weekdays.*' => ['integer', 'between:1,7'],
                'schedule.start_time' => ['required', 'date_format:H:i'],
                'schedule.end_time' => ['required', 'date_format:H:i'],
            ]
            : ['schedule' => ['exclude']];

        return [
            ...$schedule,
            'add_schedule' => ['exclude'],
            'delivery' => ['required', Rule::in(['live', 'recorded'])],
            'type' => [$creating ? 'required' : 'prohibited', Rule::enum(OfferingType::class)],
            'title' => ['required', 'string', 'max:120'],
            'subject' => ['required', 'string', 'max:80'],
            'grade' => ['nullable', 'string', 'max:40'],
            'medium' => ['nullable', Rule::in(array_keys(Offering::MEDIUMS))],
            'fee' => ['required', 'numeric', 'min:0', 'max:1000000'],
            'description' => ['nullable', 'string', 'max:2000'],
            'access_days' => ['nullable', 'integer', 'min:1', 'max:3650'],
            'starts_on' => ['nullable', 'date'],
            'ends_on' => ['nullable', 'date', 'after_or_equal:starts_on'],
            'old_lessons_access' => ['required', Rule::enum(OldLessonsAccess::class)],
            'past_lessons_access' => ['required', 'boolean'],
            'grace_days' => ['required', 'integer', 'min:0', 'max:7'],
            'is_published' => ['required', 'boolean'],
            'cover' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:4096', 'dimensions:min_width=320,min_height=180'],
            'remove_cover' => ['nullable', 'boolean'],
            // Other fees (e.g. a special offer, a free card): the "payments" permission.
            'fees' => $this->user()->hasPermission('payments') ? ['nullable', 'array', 'max:10'] : ['exclude'],
            'fees.*.id' => ['nullable', 'integer'],
            'fees.*.name' => ['required', 'string', 'max:60'],
            'fees.*.amount' => ['required', 'numeric', 'min:0', 'max:1000000'],
            // Teacher % + institute % = 100, when the class has a teacher.
            'teacher_share' => $this->choosesInstructor() ? ['nullable', 'required_with:instructor_id', 'numeric', 'min:0', 'max:100'] : ['exclude'],
            'institute_share' => $this->choosesInstructor() ? ['nullable', 'required_with:instructor_id', 'numeric', 'min:0', 'max:100'] : ['exclude'],
            'instructor_id' => $this->choosesInstructor()
                ? ['nullable', 'integer', Rule::exists('users', 'id')->where(fn ($query) => $query
                    ->where('teacher_id', app(CurrentTeacher::class)->id())
                    ->where('role', Role::Instructor->value)
                    ->where('status', 'active')
                    ->whereNull('deleted_at'))]
                : ['exclude'],
        ];
    }

    /**
     * The teacher's and the institute's shares add up to 100%.
     *
     * @return list<callable>
     */
    public function after(): array
    {
        return [function (Validator $v) {
            if (! $this->choosesInstructor() || ! $this->filled('instructor_id') || $v->errors()->hasAny(['teacher_share', 'institute_share'])) {
                return;
            }
            if (round((float) $this->input('teacher_share') + (float) $this->input('institute_share'), 2) !== 100.0) {
                $v->errors()->add('teacher_share', __('The teacher share and the institute share must add up to 100%.'));
            }
        }];
    }

    /**
     * Only the admin (or an assistant) of an institute picks the teacher.
     * An institute teacher's classes are always their own.
     */
    private function choosesInstructor(): bool
    {
        return app(CurrentTeacher::class)->require()->isInstitute()
            && ! $this->user()->isInstructor();
    }
}
