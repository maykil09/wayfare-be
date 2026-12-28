<?php

namespace App\Modules\Places\Http\Controllers;

use App\Modules\Places\Http\Requests\SearchPlacesRequest;
use App\Shared\Contracts\GeocodingProvider;
use App\Shared\Http\Controllers\ApiController;
use Illuminate\Http\JsonResponse;

/**
 * Search only: nothing is saved until a place is added to a trip.
 */
class PlaceSearchController extends ApiController
{
    public function __invoke(SearchPlacesRequest $request, GeocodingProvider $geocoding): JsonResponse
    {
        return $this->success(
            $geocoding->search($request->validated('query'), $request->near(), (int) ($request->validated('limit') ?? 10)),
            'Places retrieved successfully.',
        );
    }
}
