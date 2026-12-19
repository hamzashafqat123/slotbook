<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\Service;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Service */
class ServiceResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'description' => $this->description,
            'duration_minutes' => $this->duration_minutes,
            /** Price in minor units (pence/cents). */
            'price_cents' => $this->price_cents,
            'active' => $this->active,
            'staff_member_ids' => $this->whenLoaded('staffMembers', fn () => $this->staffMembers->pluck('id')->all()),
        ];
    }
}
