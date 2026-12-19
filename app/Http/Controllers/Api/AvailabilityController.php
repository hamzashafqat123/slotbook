<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\AvailabilityRequest;
use App\Http\Resources\SlotResource;
use App\Models\Business;
use App\Models\Service;
use App\Services\AvailabilityFinder;
use Illuminate\Http\JsonResponse;

/**
 * @tags Public
 */
class AvailabilityController extends Controller
{
    public function __construct(private readonly AvailabilityFinder $finder) {}

    /**
     * List free slots
     *
     * Free slots for a service between two local dates (business timezone), excluding
     * existing bookings and their buffers, past times, closed days and dates beyond the
     * booking window.
     *
     * @unauthenticated
     */
    public function __invoke(AvailabilityRequest $request, Business $business): JsonResponse
    {
        /** @var Service $service */
        $service = $business->services()->findOrFail($request->integer('service_id'));
        $from = $request->string('from')->toString();
        $to = $request->filled('to') ? $request->string('to')->toString() : $from;
        $staffId = $request->filled('staff_member_id') ? $request->integer('staff_member_id') : null;

        $slots = $this->finder->find($service, $from, $to, $staffId);

        return response()->json([
            'data' => array_map(fn ($slot) => new SlotResource($slot, $business->timezone), $slots),
            'meta' => [
                'business' => $business->slug,
                'timezone' => $business->timezone,
                'service_id' => $service->id,
                'duration_minutes' => $service->duration_minutes,
                'from' => $from,
                'to' => $to,
                'count' => count($slots),
            ],
        ]);
    }
}
