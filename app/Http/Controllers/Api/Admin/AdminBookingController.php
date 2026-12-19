<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Admin;

use App\Enums\BookingStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\ListBookingsRequest;
use App\Http\Requests\Admin\UpdateBookingStatusRequest;
use App\Http\Resources\BookingResource;
use App\Models\Booking;
use App\Services\BookingService;
use Carbon\CarbonImmutable;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

/**
 * @tags Admin
 */
class AdminBookingController extends Controller
{
    public function __construct(private readonly BookingService $bookings) {}

    /**
     * List bookings for a day
     *
     * Bookings whose start falls on the given local date (business timezone), ordered by start.
     */
    public function index(ListBookingsRequest $request): AnonymousResourceCollection
    {
        $business = $request->user()->business;
        $date = $request->input('date') ?? CarbonImmutable::now($business->timezone)->format('Y-m-d');
        $dayStart = CarbonImmutable::parse($date, $business->timezone);

        $bookings = $business->bookings()
            ->with('business', 'service', 'staffMember')
            ->where('start_at', '>=', $dayStart->utc())
            ->where('start_at', '<', $dayStart->addDay()->utc())
            ->when($request->filled('status'), fn ($q) => $q->where('status', $request->input('status')))
            ->orderBy('start_at')
            ->get();

        return BookingResource::collection($bookings)->additional(['meta' => ['date' => $date, 'timezone' => $business->timezone]]);
    }

    /**
     * Confirm or cancel a booking
     */
    public function update(UpdateBookingStatusRequest $request, Booking $booking): BookingResource
    {
        abort_unless($booking->business_id === $request->user()->business_id, 404);

        $booking = $request->input('status') === BookingStatus::Cancelled->value
            ? $this->bookings->cancel($booking)
            : $this->bookings->confirm($booking);

        return new BookingResource($booking->load('business', 'service', 'staffMember'));
    }
}
