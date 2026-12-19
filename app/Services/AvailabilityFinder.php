<?php

declare(strict_types=1);

namespace App\Services;

use App\Domain\Availability\AvailabilityService;
use App\Domain\Availability\Slot;
use App\Models\Booking;
use App\Models\Service;
use Carbon\CarbonImmutable;

/**
 * Loads the data the pure AvailabilityService needs from the database.
 *
 * "Lanes" are the independent calendars a service can be booked on: one per
 * staff member who performs it, or lane 0 (the business's shared calendar)
 * for services without staff.
 */
final class AvailabilityFinder
{
    public function __construct(private readonly AvailabilityService $availability) {}

    /** @return list<Slot> */
    public function find(Service $service, string $fromDate, string $toDate, ?int $staffMemberId = null): array
    {
        $business = $service->business;
        $business->loadMissing('openingHours');
        $schedule = $business->toSchedule();
        $lanes = $this->lanesFor($service, $staffMemberId);

        // Bookings that could touch the range: pad by a day for timezone offsets
        // and by the buffer, then let the pure service do the precise work.
        $from = CarbonImmutable::parse($fromDate, $business->timezone)->utc()->subDay()->subMinutes($business->buffer_minutes);
        $to = CarbonImmutable::parse($toDate, $business->timezone)->utc()->addDays(2)->addMinutes($business->buffer_minutes);

        $busyByLane = array_fill_keys($lanes, []);
        Booking::query()
            ->where('business_id', $business->id)
            ->active()
            ->where('start_at', '<', $to)
            ->where('end_at', '>', $from)
            ->get(['staff_member_id', 'start_at', 'end_at'])
            ->each(function (Booking $booking) use (&$busyByLane): void {
                $lane = $booking->staff_member_id ?? 0;
                if (array_key_exists($lane, $busyByLane)) {
                    $busyByLane[$lane][] = $booking->interval();
                }
            });

        return $this->availability->slots(
            $schedule,
            $service->duration_minutes,
            $fromDate,
            $toDate,
            $busyByLane,
            CarbonImmutable::now(),
        );
    }

    /**
     * @return list<int> staff member ids, or [0] for the shared calendar
     */
    public function lanesFor(Service $service, ?int $staffMemberId = null): array
    {
        $staffIds = $service->staffMembers()->pluck('staff_members.id')->map(fn ($id) => (int) $id)->all();

        if ($staffIds === []) {
            return [0];
        }

        return $staffMemberId === null ? $staffIds : array_values(array_intersect($staffIds, [$staffMemberId]));
    }
}
