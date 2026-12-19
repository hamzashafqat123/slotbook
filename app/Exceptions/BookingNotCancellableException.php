<?php

declare(strict_types=1);

namespace App\Exceptions;

final class BookingNotCancellableException extends ApiException
{
    public function status(): int
    {
        return 409;
    }

    public function title(): string
    {
        return 'Booking cannot be cancelled';
    }

    public function type(): string
    {
        return 'booking-not-cancellable';
    }
}
