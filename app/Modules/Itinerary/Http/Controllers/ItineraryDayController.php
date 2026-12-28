<?php

namespace App\Modules\Itinerary\Http\Controllers;

use App\Modules\Itinerary\Http\Requests\SaveItineraryDayRequest;
use App\Modules\Itinerary\Http\Resources\ItineraryDayResource;
use App\Modules\Itinerary\Models\ItineraryDay;
use App\Modules\Itinerary\Services\ItineraryService;
use App\Modules\Trips\Models\Trip;
use App\Shared\Http\Controllers\ApiController;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Gate;

class ItineraryDayController extends ApiController
{
    public function __construct(
        private readonly ItineraryService $itineraryService,
    ) {}

    public function store(SaveItineraryDayRequest $request, Trip $trip): JsonResponse
    {
        $day = $this->itineraryService->addDay($trip, $request->validated());

        return $this->success((new ItineraryDayResource($day))->resolve($request), 'Itinerary day added successfully.', 201);
    }

    public function update(SaveItineraryDayRequest $request, Trip $trip, ItineraryDay $itineraryDay): JsonResponse
    {
        $day = $this->itineraryService->updateDay($itineraryDay, $request->validated());

        return $this->success((new ItineraryDayResource($day))->resolve($request), 'Itinerary day updated successfully.');
    }

    public function destroy(Trip $trip, ItineraryDay $itineraryDay): JsonResponse
    {
        Gate::authorize('manage', $trip);
        $this->itineraryService->removeDay($itineraryDay);

        return $this->success(null, 'Itinerary day removed successfully.');
    }
}
