<?php

declare(strict_types=1);

namespace App\Exceptions;

/** The requested time is never bookable: closed, past, off-grid or outside the window (422). */
final class SlotNotBookableException extends ApiException
{
    public function __construct(string $message = 'That time is not a bookable slot for this service.')
    {
        parent::__construct($message);
    }

    public function status(): int
    {
        return 422;
    }

    public function title(): string
    {
        return 'Slot not bookable';
    }

    public function type(): string
    {
        return 'slot-not-bookable';
    }
}
