<?php

namespace App\Modules\Maps\Http\Controllers;

use App\Modules\Itinerary\Models\ItineraryDay;
use App\Modules\Maps\Services\ItineraryRouteService;
use App\Modules\Trips\Models\Trip;
use App\Shared\Http\Controllers\ApiController;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Gate;

class ItineraryDayRouteController extends ApiController
{
    public function __invoke(Trip $trip, ItineraryDay $itineraryDay, ItineraryRouteService $routeService): JsonResponse
    {
        Gate::authorize('participate', $trip);

        return $this->success($routeService->forDay($itineraryDay), 'Route retrieved successfully.');
    }
}
