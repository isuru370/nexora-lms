<?php

namespace App\Enums;

/**
 * What a site (tenant) is.
 *
 *  teacher   one teacher (the owner) and optional assistants
 *  institute an institute admin (the owner) and many teachers
 */
enum SiteKind: string
{
    case Teacher = 'teacher';
    case Institute = 'institute';

    public function label(): string
    {
        return match ($this) {
            self::Teacher => __('Teacher'),
            self::Institute => __('Institute'),
        };
    }
}
