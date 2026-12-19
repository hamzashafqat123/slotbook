<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\ServiceRequest;
use App\Http\Resources\ServiceResource;
use App\Models\Service;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\DB;

/**
 * @tags Admin
 */
class AdminServiceController extends Controller
{
    /** List services */
    public function index(Request $request): AnonymousResourceCollection
    {
        return ServiceResource::collection(
            $request->user()->business->services()->with('staffMembers')->orderBy('id')->get(),
        );
    }

    /** Create a service */
    public function store(ServiceRequest $request): JsonResponse
    {
        $service = DB::transaction(function () use ($request): Service {
            $service = $request->user()->business->services()->create($request->safe()->except('staff_member_ids'));
            $service->staffMembers()->sync($request->validated('staff_member_ids', []));

            return $service;
        });

        return (new ServiceResource($service->load('staffMembers')))->response()->setStatusCode(201);
    }

    /** Update a service */
    public function update(ServiceRequest $request, Service $service): ServiceResource
    {
        $this->ensureOwned($request, $service);

        DB::transaction(function () use ($request, $service): void {
            $service->update($request->safe()->except('staff_member_ids'));
            if ($request->has('staff_member_ids')) {
                $service->staffMembers()->sync($request->validated('staff_member_ids', []));
            }
        });

        return new ServiceResource($service->load('staffMembers'));
    }

    /**
     * Deactivate a service
     *
     * Soft-removes the service from booking; existing bookings are kept.
     */
    public function destroy(Request $request, Service $service): ServiceResource
    {
        $this->ensureOwned($request, $service);
        $service->update(['active' => false]);

        return new ServiceResource($service->load('staffMembers'));
    }

    /** Another business's service is reported as not found, not forbidden. */
    private function ensureOwned(Request $request, Service $service): void
    {
        abort_unless($service->business_id === $request->user()->business_id, 404);
    }
}
