<?php

namespace App\Enums;

enum Role: string
{
    case SuperAdmin = 'super_admin';
    // The site owner: the teacher on a teacher site, the admin on an institute site.
    case Teacher = 'teacher';
    case Assistant = 'assistant';
    // A teacher on an institute site: manages only their own classes.
    case Instructor = 'instructor';
    case Student = 'student';

    public function label(): string
    {
        return match ($this) {
            self::SuperAdmin => __('Super Admin'),
            self::Teacher => __('Teacher'),
            self::Assistant => __('Assistant'),
            self::Instructor => __('Teacher'),
            self::Student => __('Student'),
        };
    }

    /**
     * Roles that log in to the panel at /manage.
     *
     * @return list<self>
     */
    public static function panel(): array
    {
        return [self::Teacher, self::Assistant, self::Instructor];
    }

    /**
     * @return list<string>
     */
    public static function panelValues(): array
    {
        return array_map(fn (self $role) => $role->value, self::panel());
    }
}
