<?php

declare(strict_types=1);

namespace App\Enums;

enum BookingStatus: string
{
    case Pending = 'pending';
    case Confirmed = 'confirmed';
    case Cancelled = 'cancelled';

    /** Statuses that occupy a slot. */
    public static function active(): array
    {
        return [self::Pending->value, self::Confirmed->value];
    }
}
