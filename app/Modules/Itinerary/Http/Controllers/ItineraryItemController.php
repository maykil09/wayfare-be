<?php

namespace App\Modules\Itinerary\Http\Controllers;

use App\Modules\Itinerary\Http\Requests\SaveItineraryItemRequest;
use App\Modules\Itinerary\Http\Resources\ItineraryItemResource;
use App\Modules\Itinerary\Models\ItineraryDay;
use App\Modules\Itinerary\Models\ItineraryItem;
use App\Modules\Itinerary\Services\ItineraryService;
use App\Modules\Trips\Models\Trip;
use App\Shared\Http\Controllers\ApiController;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Gate;

class ItineraryItemController extends ApiController
{
    public function __construct(
        private readonly ItineraryService $itineraryService,
    ) {}

    public function store(SaveItineraryItemRequest $request, Trip $trip, ItineraryDay $itineraryDay): JsonResponse
    {
        $item = $this->itineraryService->addItem($itineraryDay, $request->user(), $request->validated());

        return $this->success((new ItineraryItemResource($item))->resolve($request), 'Activity added successfully.', 201);
    }

    public function update(SaveItineraryItemRequest $request, Trip $trip, ItineraryItem $itineraryItem): JsonResponse
    {
        $item = $this->itineraryService->updateItem($trip, $itineraryItem, $request->validated());

        return $this->success((new ItineraryItemResource($item))->resolve($request), 'Activity updated successfully.');
    }

    public function destroy(Trip $trip, ItineraryItem $itineraryItem): JsonResponse
    {
        Gate::authorize('manage', $trip);
        $this->itineraryService->removeItem($trip, $itineraryItem);

        return $this->success(null, 'Activity removed successfully.');
    }
}
