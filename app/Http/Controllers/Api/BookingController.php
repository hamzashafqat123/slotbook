<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Exceptions\BookingNotCancellableException;
use App\Exceptions\SlotNotBookableException;
use App\Exceptions\SlotUnavailableException;
use App\Http\Controllers\Controller;
use App\Http\Requests\StoreBookingRequest;
use App\Http\Resources\BookingResource;
use App\Models\Booking;
use App\Services\BookingService;
use Illuminate\Http\JsonResponse;

/**
 * @tags Public
 */
class BookingController extends Controller
{
    public function __construct(private readonly BookingService $bookings) {}

    /**
     * Create a booking
     *
     * Books a slot returned by the availability endpoint. Race-safe: concurrent requests
     * for the same slot produce exactly one 201 and the rest 409. Send an
     * `Idempotency-Key` header to make retries safe: a repeat with the same key and body
     * replays the first response.
     *
     * @unauthenticated
     *
     * @header Idempotency-Key Client-generated unique key (e.g. a UUID), 1-255 printable ASCII characters.
     *
     * @response 201 BookingResource
     *
     * @throws SlotUnavailableException 409 when the slot is already taken
     * @throws SlotNotBookableException 422 when the time is not a bookable slot
     */
    public function store(StoreBookingRequest $request): JsonResponse
    {
        $booking = $this->bookings->create($request->toNewBooking());
        $booking->load('business', 'service', 'staffMember');

        return (new BookingResource($booking))->withCancellationToken()->response()->setStatusCode(201);
    }

    /**
     * Show a booking by cancellation token
     *
     * @unauthenticated
     */
    public function showByToken(string $token): BookingResource
    {
        return new BookingResource($this->findByToken($token));
    }

    /**
     * Cancel a booking by cancellation token
     *
     * The token is the one returned when the booking was created and linked in the
     * confirmation email. Frees the slot immediately.
     *
     * @unauthenticated
     *
     * @throws BookingNotCancellableException 409 when already cancelled or already started
     */
    public function cancelByToken(string $token): BookingResource
    {
        return new BookingResource($this->bookings->cancel($this->findByToken($token)));
    }

    private function findByToken(string $token): Booking
    {
        return Booking::query()
            ->with('business', 'service', 'staffMember')
            ->where('cancellation_token', $token)
            ->firstOrFail();
    }
}
