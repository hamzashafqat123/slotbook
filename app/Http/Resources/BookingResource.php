<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\Booking;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Booking */
class BookingResource extends JsonResource
{
    /** Include the cancellation token (only in the creation response to the customer). */
    private bool $withToken = false;

    public function withCancellationToken(): static
    {
        $this->withToken = true;

        return $this;
    }

    public function toArray(Request $request): array
    {
        $tz = $this->business?->timezone ?? 'UTC';

        return [
            'id' => $this->id,
            'status' => $this->status->value,
            'service' => new ServiceResource($this->whenLoaded('service')),
            'staff_member' => new StaffMemberResource($this->whenLoaded('staffMember')),
            /** UTC ISO 8601. */
            'start_at' => $this->start_at->toIso8601ZuluString(),
            'end_at' => $this->end_at->toIso8601ZuluString(),
            /** Start in the business timezone, ISO 8601 with offset. */
            'local_start' => $this->start_at->setTimezone($tz)->toIso8601String(),
            'customer' => [
                'name' => $this->customer_name,
                'email' => $this->customer_email,
                'phone' => $this->customer_phone,
            ],
            /** Present only in the response that created the booking. Keep it: it is the only way to cancel without an account. */
            'cancellation_token' => $this->when($this->withToken, fn () => $this->cancellation_token),
            'cancelled_at' => $this->cancelled_at?->toIso8601ZuluString(),
            'created_at' => $this->created_at->toIso8601ZuluString(),
        ];
    }
}
