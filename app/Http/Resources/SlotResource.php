<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Domain\Availability\Slot;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @property Slot $resource
 */
class SlotResource extends JsonResource
{
    public function __construct(Slot $slot, private readonly string $timezone)
    {
        parent::__construct($slot);
    }

    public function toArray(Request $request): array
    {
        $slot = $this->resource;
        $local = $slot->start->setTimezone($this->timezone);

        return [
            /** Slot start, UTC ISO 8601. Send this back as `start_at` when booking. */
            'start' => $slot->start->toIso8601ZuluString(),
            'end' => $slot->end->toIso8601ZuluString(),
            /** Local date in the business timezone. */
            'local_date' => $local->format('Y-m-d'),
            /** Local wall-clock time in the business timezone. */
            'local_time' => $local->format('H:i'),
            /** Staff free for this slot (empty for shared-calendar services). */
            'staff_member_ids' => array_values(array_filter($slot->resourceIds, fn (int $id) => $id !== 0)),
        ];
    }
}
