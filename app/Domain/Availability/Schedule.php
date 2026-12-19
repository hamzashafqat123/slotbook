<?php

declare(strict_types=1);

namespace App\Domain\Availability;

use DateTimeZone;
use InvalidArgumentException;

/**
 * Everything the availability calculation needs to know about a business.
 * Plain value object: no framework or database dependencies.
 */
final readonly class Schedule
{
    /**
     * @param  array<int, array{0: string, 1: string}>  $openingHours  ISO weekday (1 = Monday … 7 = Sunday) => [opens 'H:i', closes 'H:i'] in local time. Missing weekday = closed.
     */
    public function __construct(
        public string $timezone,
        public array $openingHours,
        public int $slotLengthMinutes,
        public int $bufferMinutes = 0,
        public int $bookingWindowDays = 30,
    ) {
        if (! in_array($timezone, DateTimeZone::listIdentifiers(), true)) {
            throw new InvalidArgumentException("Unknown timezone [{$timezone}].");
        }
        if ($slotLengthMinutes < 5) {
            throw new InvalidArgumentException('Slot length must be at least 5 minutes.');
        }
        if ($bufferMinutes < 0 || $bookingWindowDays < 0) {
            throw new InvalidArgumentException('Buffer and booking window cannot be negative.');
        }
        foreach ($openingHours as $weekday => [$opens, $closes]) {
            if ($weekday < 1 || $weekday > 7) {
                throw new InvalidArgumentException("Invalid ISO weekday [{$weekday}].");
            }
            if (strcmp($opens, $closes) >= 0) {
                throw new InvalidArgumentException("Opening hours for weekday {$weekday} must close after they open.");
            }
        }
    }

    /** @return array{0: string, 1: string}|null */
    public function hoursFor(int $isoWeekday): ?array
    {
        return $this->openingHours[$isoWeekday] ?? null;
    }
}
