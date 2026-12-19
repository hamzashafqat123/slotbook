<?php

declare(strict_types=1);

namespace App\Domain\Availability;

use Carbon\CarbonImmutable;
use InvalidArgumentException;

/**
 * Computes free slots for a date range.
 *
 * Pure function of its inputs: no database, no clock (the caller passes "now"),
 * no framework. Dates are interpreted in the business's timezone; every returned
 * instant is UTC.
 */
final class AvailabilityService
{
    public const MAX_RANGE_DAYS = 31;

    /**
     * @param  string  $fromDate  local date 'Y-m-d' (inclusive)
     * @param  string  $toDate  local date 'Y-m-d' (inclusive)
     * @param  array<int, list<Interval>>  $busyByResource  resource id (staff lane) => busy intervals in UTC
     * @return list<Slot>
     */
    public function slots(
        Schedule $schedule,
        int $durationMinutes,
        string $fromDate,
        string $toDate,
        array $busyByResource,
        CarbonImmutable $now,
    ): array {
        if ($durationMinutes < 1) {
            throw new InvalidArgumentException('Duration must be positive.');
        }

        // Iterate calendar dates as plain dates (UTC-anchored) so that local
        // midnight quirks in exotic timezones cannot skip or repeat a day.
        $cursor = $this->parseDate($fromDate);
        $last = $this->parseDate($toDate);

        if ($last < $cursor) {
            throw new InvalidArgumentException('The end date must not be before the start date.');
        }
        if ($cursor->diffInDays($last) >= self::MAX_RANGE_DAYS) {
            throw new InvalidArgumentException('The date range may span at most '.self::MAX_RANGE_DAYS.' days.');
        }

        $tz = $schedule->timezone;
        $today = $this->parseDate($now->setTimezone($tz)->format('Y-m-d'));
        $lastBookable = $today->addDays($schedule->bookingWindowDays);

        if ($cursor < $today) {
            $cursor = $today;
        }
        if ($last > $lastBookable) {
            $last = $lastBookable;
        }

        $nowUtc = $now->utc();
        $slots = [];

        for (; $cursor <= $last; $cursor = $cursor->addDay()) {
            $hours = $schedule->hoursFor($cursor->dayOfWeekIso);
            if ($hours === null) {
                continue; // closed day
            }

            $date = $cursor->format('Y-m-d');
            // Local wall-clock times -> absolute UTC instants. On DST days this
            // yields the correct offset for opening and closing independently.
            $open = CarbonImmutable::parse("{$date} {$hours[0]}", $tz)->utc();
            $close = CarbonImmutable::parse("{$date} {$hours[1]}", $tz)->utc();

            // Step in absolute time: across a DST jump there are no duplicate or
            // non-existent local times.
            for ($start = $open; $start->addMinutes($durationMinutes) <= $close; $start = $start->addMinutes($schedule->slotLengthMinutes)) {
                if ($start <= $nowUtc) {
                    continue; // past (or starting right now)
                }

                $candidate = new Interval($start, $start->addMinutes($durationMinutes));
                $free = [];
                foreach ($busyByResource as $resourceId => $busy) {
                    if (! $this->conflicts($candidate, $busy, $schedule->bufferMinutes)) {
                        $free[] = (int) $resourceId;
                    }
                }

                if ($free !== []) {
                    $slots[] = new Slot($candidate->start, $candidate->end, $free);
                }
            }
        }

        return $slots;
    }

    /**
     * Is the given UTC start time a bookable slot for the given resource?
     *
     * @param  list<Interval>  $busy
     */
    public function isAvailable(
        Schedule $schedule,
        int $durationMinutes,
        CarbonImmutable $start,
        int $resourceId,
        array $busy,
        CarbonImmutable $now,
    ): bool {
        $localDate = $start->setTimezone($schedule->timezone)->format('Y-m-d');
        $slots = $this->slots($schedule, $durationMinutes, $localDate, $localDate, [$resourceId => $busy], $now);

        foreach ($slots as $slot) {
            if ($slot->start->equalTo($start)) {
                return true;
            }
        }

        return false;
    }

    /** @param list<Interval> $busy */
    private function conflicts(Interval $candidate, array $busy, int $bufferMinutes): bool
    {
        // A new booking must keep `buffer` minutes clear on both sides of an
        // existing one, so we grow the candidate rather than every busy block.
        $padded = $candidate->expand($bufferMinutes);

        foreach ($busy as $interval) {
            if ($padded->overlaps($interval)) {
                return true;
            }
        }

        return false;
    }

    private function parseDate(string $date): CarbonImmutable
    {
        $parsed = CarbonImmutable::createFromFormat('!Y-m-d', $date, 'UTC');
        if ($parsed === false || $parsed->format('Y-m-d') !== $date) {
            throw new InvalidArgumentException("Invalid date [{$date}], expected Y-m-d.");
        }

        return $parsed;
    }
}
