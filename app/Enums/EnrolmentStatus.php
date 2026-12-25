<?php

namespace App\Enums;

enum EnrolmentStatus: string
{
    /** Course joined, waiting for payment. */
    case Pending = 'pending';
    case Active = 'active';
    case Suspended = 'suspended';
    case Cancelled = 'cancelled';

    public function label(): string
    {
        return match ($this) {
            self::Pending => __('Waiting for payment'),
            self::Active => __('Active'),
            self::Suspended => __('Suspended'),
            self::Cancelled => __('Removed'),
        };
    }
}
