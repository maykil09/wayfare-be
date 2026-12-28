<?php

namespace App\Modules\Places\Http\Controllers;

use App\Modules\Places\Http\Requests\ListTripPlacesRequest;
use App\Modules\Places\Http\Requests\StoreTripPlaceRequest;
use App\Modules\Places\Http\Requests\UpdateTripPlaceRequest;
use App\Modules\Places\Http\Resources\TripPlaceResource;
use App\Modules\Places\Models\TripPlace;
use App\Modules\Places\Services\TripPlaceService;
use App\Modules\Trips\Models\Trip;
use App\Shared\Http\Controllers\ApiController;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class TripPlaceController extends ApiController
{
    public function __construct(
        private readonly TripPlaceService $tripPlaceService,
    ) {}

    public function index(ListTripPlacesRequest $request, Trip $trip): JsonResponse
    {
        return $this->success(
            TripPlaceResource::collection($this->tripPlaceService->list($trip, $request->user(), $request->validated()))->resolve($request),
            'Trip places retrieved successfully.',
        );
    }

    public function store(StoreTripPlaceRequest $request, Trip $trip): JsonResponse
    {
        $tripPlace = $this->tripPlaceService->add($trip, $request->user(), $request->validated());

        return $this->success((new TripPlaceResource($tripPlace))->resolve($request), 'Place added successfully.', 201);
    }

    public function update(UpdateTripPlaceRequest $request, Trip $trip, TripPlace $tripPlace): JsonResponse
    {
        $tripPlace = $this->tripPlaceService->update($tripPlace, $request->user(), $request->validated());

        return $this->success((new TripPlaceResource($tripPlace))->resolve($request), 'Trip place updated successfully.');
    }

    public function destroy(Request $request, Trip $trip, TripPlace $tripPlace): JsonResponse
    {
        Gate::authorize('delete', $tripPlace);
        $this->tripPlaceService->remove($tripPlace, $request->user());

        return $this->success(null, 'Place removed successfully.');
    }
}
