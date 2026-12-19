<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\Business;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Business */
class BusinessResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'slug' => $this->slug,
            /** IANA timezone; all local dates and opening hours are in this zone. */
            'timezone' => $this->timezone,
            'currency' => $this->currency,
            'slot_length_minutes' => $this->slot_length_minutes,
            'buffer_minutes' => $this->buffer_minutes,
            'booking_window_days' => $this->booking_window_days,
            'auto_confirm' => $this->auto_confirm,
            'opening_hours' => OpeningHourResource::collection($this->whenLoaded('openingHours')),
            'services' => ServiceResource::collection($this->whenLoaded('services')),
            'staff' => StaffMemberResource::collection($this->whenLoaded('staffMembers')),
        ];
    }
}
