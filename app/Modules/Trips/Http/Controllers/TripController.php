<?php

namespace App\Modules\Trips\Http\Controllers;

use App\Modules\Trips\Http\Requests\ListTripsRequest;
use App\Modules\Trips\Http\Requests\StoreTripRequest;
use App\Modules\Trips\Http\Requests\UpdateTripRequest;
use App\Modules\Trips\Http\Resources\TripResource;
use App\Modules\Trips\Models\Trip;
use App\Modules\Trips\Services\TripService;
use App\Shared\Http\Controllers\ApiController;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class TripController extends ApiController
{
    public function __construct(
        private readonly TripService $tripService,
    ) {}

    public function index(ListTripsRequest $request): JsonResponse
    {
        $trips = $this->tripService->listFor($request->user(), $request->validated());

        return $this->success(
            TripResource::collection($trips->items())->resolve($request),
            'Trips retrieved successfully.',
            meta: [
                'current_page' => $trips->currentPage(),
                'last_page' => $trips->lastPage(),
                'per_page' => $trips->perPage(),
                'total' => $trips->total(),
            ],
        );
    }

    public function store(StoreTripRequest $request): JsonResponse
    {
        $trip = $this->tripService->create($request->user(), $request->validated());

        return $this->success((new TripResource($trip))->resolve($request), 'Trip created successfully.', 201);
    }

    public function show(Request $request, Trip $trip): JsonResponse
    {
        Gate::authorize('view', $trip);

        return $this->success((new TripResource($trip))->resolve($request), 'Trip retrieved successfully.');
    }

    public function update(UpdateTripRequest $request, Trip $trip): JsonResponse
    {
        $trip = $this->tripService->update($trip, $request->validated());

        return $this->success((new TripResource($trip))->resolve($request), 'Trip updated successfully.');
    }

    public function destroy(Trip $trip): JsonResponse
    {
        Gate::authorize('manage', $trip);
        $this->tripService->delete($trip);

        return $this->success(null, 'Trip deleted successfully.');
    }
}
