<?php

namespace App\Modules\Suggestions\Http\Controllers;

use App\Modules\Suggestions\Http\Resources\RankedPlaceResource;
use App\Modules\Suggestions\Services\RankingService;
use App\Modules\Trips\Models\Trip;
use App\Shared\Http\Controllers\ApiController;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class PlaceRankingController extends ApiController
{
    public function __invoke(Request $request, Trip $trip, RankingService $rankingService): JsonResponse
    {
        Gate::authorize('participate', $trip);

        return $this->success(
            RankedPlaceResource::collection($rankingService->rank($trip, $request->user()))->resolve($request),
            'Place ranking retrieved successfully.',
        );
    }
}
