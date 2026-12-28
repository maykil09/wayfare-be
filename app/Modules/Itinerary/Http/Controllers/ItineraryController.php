<?php

namespace App\Modules\Itinerary\Http\Controllers;

use App\Modules\Itinerary\Http\Requests\ReorderItineraryRequest;
use App\Modules\Itinerary\Http\Requests\ShowItineraryRequest;
use App\Modules\Itinerary\Http\Resources\ItineraryDayResource;
use App\Modules\Itinerary\Services\ItineraryService;
use App\Modules\Trips\Models\Trip;
use App\Shared\Http\Controllers\ApiController;
use Illuminate\Http\JsonResponse;

class ItineraryController extends ApiController
{
    public function __construct(
        private readonly ItineraryService $itineraryService,
    ) {}

    public function show(ShowItineraryRequest $request, Trip $trip): JsonResponse
    {
        return $this->success(
            ItineraryDayResource::collection($this->itineraryService->days($trip, $request->validated('date')))->resolve($request),
            'Itinerary retrieved successfully.',
        );
    }

    public function reorder(ReorderItineraryRequest $request, Trip $trip): JsonResponse
    {
        $this->itineraryService->reorder($trip, $request->validated('days'));

        return $this->success(
            ItineraryDayResource::collection($this->itineraryService->days($trip))->resolve($request),
            'Itinerary reordered successfully.',
        );
    }
}
