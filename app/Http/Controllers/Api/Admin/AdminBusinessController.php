<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\UpdateBusinessRequest;
use App\Http\Requests\Admin\UpdateOpeningHoursRequest;
use App\Http\Resources\BusinessResource;
use App\Models\Business;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * @tags Admin
 */
class AdminBusinessController extends Controller
{
    /** Show my business */
    public function show(Request $request): BusinessResource
    {
        return new BusinessResource($this->business($request)->load('openingHours', 'services.staffMembers', 'staffMembers'));
    }

    /** Update business settings */
    public function update(UpdateBusinessRequest $request): BusinessResource
    {
        $business = $this->business($request);
        $business->update($request->validated());

        return new BusinessResource($business->load('openingHours'));
    }

    /**
     * Replace weekly opening hours
     *
     * Weekdays not listed become closed.
     */
    public function updateHours(UpdateOpeningHoursRequest $request): BusinessResource
    {
        $business = $this->business($request);

        DB::transaction(function () use ($business, $request): void {
            $business->openingHours()->delete();
            $business->openingHours()->createMany($request->validated('hours'));
        });

        return new BusinessResource($business->load('openingHours'));
    }

    private function business(Request $request): Business
    {
        return $request->user()->business;
    }
}
