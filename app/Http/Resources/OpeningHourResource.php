<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\OpeningHour;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin OpeningHour */
class OpeningHourResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            /** ISO weekday: 1 = Monday ... 7 = Sunday. */
            'weekday' => $this->weekday,
            'opens_at' => $this->opens_at,
            'closes_at' => $this->closes_at,
        ];
    }
}
