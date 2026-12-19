<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\BusinessResource;
use App\Models\Business;

/**
 * @tags Public
 */
class BusinessController extends Controller
{
    /**
     * Show a business
     *
     * Public profile: settings, weekly opening hours, active services and staff.
     *
     * @unauthenticated
     */
    public function show(Business $business): BusinessResource
    {
        $business->load([
            'openingHours',
            'services' => fn ($q) => $q->where('active', true)->with('staffMembers')->orderBy('id'),
            'staffMembers' => fn ($q) => $q->orderBy('id'),
        ]);

        return new BusinessResource($business);
    }
}
