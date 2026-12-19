<?php

declare(strict_types=1);

namespace App\Services;

use App\Domain\Availability\AvailabilityService;
use App\Enums\BookingStatus;
use App\Exceptions\BookingNotCancellableException;
use App\Exceptions\SlotNotBookableException;
use App\Exceptions\SlotUnavailableException;
use App\Models\Booking;
use App\Models\Business;
use App\Models\Service;
use App\Models\StaffMember;
use App\Notifications\BookingConfirmation;
use Carbon\CarbonImmutable;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;

/**
 * Creates and changes bookings. The only place that writes to `bookings`.
 *
 * Double booking is prevented by three layers:
 *  1. inside one transaction, the calendar owner row (staff member, or the
 *     business for shared-calendar services) is locked with SELECT ... FOR UPDATE
 *     on PostgreSQL; on SQLite a no-op UPDATE of that row takes the database
 *     write lock up front, which serialises writers the same way;
 *  2. with the lock held, overlapping active bookings (plus buffers) are
 *     re-read and the slot is re-validated by the AvailabilityService;
 *  3. a partial unique index on (business, staff lane, start_at) for active
 *     bookings rejects anything that slips past, which we map to 409.
 */
final class BookingService
{
    public function __construct(
        private readonly AvailabilityService $availability,
        private readonly AvailabilityFinder $finder,
        private readonly ConnectionInterface $db,
    ) {}

    /**
     * @throws SlotNotBookableException when the time is never bookable (closed, past, off-grid)
     * @throws SlotUnavailableException when the slot is taken
     */
    public function create(NewBooking $input): Booking
    {
        /** @var Service $service */
        $service = Service::query()->with('business.openingHours')->findOrFail($input->serviceId);
        $business = $service->business;
        $schedule = $business->toSchedule();
        $start = $input->startAt->utc();
        $end = $start->addMinutes($service->duration_minutes);
        $now = CarbonImmutable::now();

        // Cheap, lock-free check first: is this a real slot at all?
        if (! $this->availability->isAvailable($schedule, $service->duration_minutes, $start, 0, [], $now)) {
            throw new SlotNotBookableException;
        }

        $lanes = $this->finder->lanesFor($service, $input->staffMemberId);
        if ($lanes === []) {
            throw new SlotNotBookableException('That staff member does not perform this service.');
        }

        try {
            $booking = $this->db->transaction(function () use ($business, $service, $lanes, $schedule, $start, $end, $now, $input): Booking {
                $this->lockLanes($business, $lanes);

                foreach ($lanes as $lane) {
                    $busy = Booking::query()
                        ->inLaneOverlapping(
                            $business->id,
                            $lane === 0 ? null : $lane,
                            $start->subMinutes($business->buffer_minutes),
                            $end->addMinutes($business->buffer_minutes),
                        )
                        ->lockForUpdate()
                        ->get()
                        ->map(fn (Booking $b) => $b->interval())
                        ->all();

                    if (! $this->availability->isAvailable($schedule, $service->duration_minutes, $start, $lane, $busy, $now)) {
                        continue; // this staff member is busy, try the next one
                    }

                    return Booking::query()->create([
                        'business_id' => $business->id,
                        'service_id' => $service->id,
                        'staff_member_id' => $lane === 0 ? null : $lane,
                        'customer_name' => $input->customerName,
                        'customer_email' => $input->customerEmail,
                        'customer_phone' => $input->customerPhone,
                        'start_at' => $start,
                        'end_at' => $end,
                        'status' => $business->auto_confirm ? BookingStatus::Confirmed : BookingStatus::Pending,
                        'cancellation_token' => Str::random(48),
                        // Short-notice bookings: the confirmation doubles as the reminder.
                        'reminder_sent_at' => $start->lessThanOrEqualTo($now->addHours((int) config('slotbook.reminder_hours_before'))) ? $now : null,
                    ]);
                }

                throw new SlotUnavailableException;
            }, attempts: 3);
        } catch (UniqueConstraintViolationException) {
            throw new SlotUnavailableException;
        }

        $this->sendConfirmation($booking);

        return $booking;
    }

    /** Customer- or admin-initiated cancellation. Frees the slot immediately. */
    public function cancel(Booking $booking): Booking
    {
        if ($booking->status === BookingStatus::Cancelled) {
            throw new BookingNotCancellableException('This booking is already cancelled.');
        }
        if ($booking->start_at->lessThanOrEqualTo(CarbonImmutable::now())) {
            throw new BookingNotCancellableException('Bookings cannot be cancelled after they have started.');
        }

        $booking->update(['status' => BookingStatus::Cancelled, 'cancelled_at' => CarbonImmutable::now()]);

        return $booking;
    }

    /** Admin approval of a pending booking. */
    public function confirm(Booking $booking): Booking
    {
        if ($booking->status === BookingStatus::Confirmed) {
            return $booking;
        }
        if ($booking->status === BookingStatus::Cancelled) {
            throw new BookingNotCancellableException('A cancelled booking cannot be confirmed; the slot may have been rebooked.');
        }

        $booking->update(['status' => BookingStatus::Confirmed]);
        $this->sendConfirmation($booking);

        return $booking;
    }

    /**
     * Serialise writers per calendar owner. Must be the first statement in the transaction.
     *
     * @param  list<int>  $lanes
     */
    private function lockLanes(Business $business, array $lanes): void
    {
        $query = $lanes === [0]
            ? Business::query()->whereKey($business->id)
            : StaffMember::query()->whereKey($lanes);

        if ($this->db->getDriverName() === 'sqlite') {
            // SQLite has no row locks and ignores FOR UPDATE. A no-op write as the
            // first statement takes the database write lock before we read, so a
            // competing transaction waits (busy_timeout) instead of reading stale
            // data and failing later with "database is locked".
            $query->toBase()->update(['id' => DB::raw('id')]);

            return;
        }

        // PostgreSQL: SELECT ... FOR UPDATE, in a fixed order so two requests cannot deadlock.
        $query->orderBy('id')->lockForUpdate()->get();
    }

    private function sendConfirmation(Booking $booking): void
    {
        Notification::route('mail', [$booking->customer_email => $booking->customer_name])
            ->notify(new BookingConfirmation($booking));
    }
}
