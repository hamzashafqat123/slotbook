<?php

declare(strict_types=1);

namespace App\Exceptions;

/** The slot is valid but someone else holds it (409). */
final class SlotUnavailableException extends ApiException
{
    public function __construct(string $message = 'That slot has just been booked. Please pick another time.')
    {
        parent::__construct($message);
    }

    public function status(): int
    {
        return 409;
    }

    public function title(): string
    {
        return 'Slot unavailable';
    }

    public function type(): string
    {
        return 'slot-unavailable';
    }
}
