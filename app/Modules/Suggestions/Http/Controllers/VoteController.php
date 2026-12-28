<?php

namespace App\Modules\Suggestions\Http\Controllers;

use App\Modules\Places\Http\Resources\TripPlaceResource;
use App\Modules\Places\Models\TripPlace;
use App\Modules\Places\Services\TripPlaceService;
use App\Modules\Suggestions\Http\Requests\VoteRequest;
use App\Modules\Suggestions\Services\VoteService;
use App\Modules\Trips\Models\Trip;
use App\Shared\Http\Controllers\ApiController;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class VoteController extends ApiController
{
    public function __construct(
        private readonly VoteService $voteService,
        private readonly TripPlaceService $tripPlaceService,
    ) {}

    public function update(VoteRequest $request, Trip $trip, TripPlace $tripPlace): JsonResponse
    {
        $this->voteService->vote($tripPlace, $request->user(), $request->integer('value'));

        return $this->respond($request, $tripPlace, 'Vote saved successfully.');
    }

    public function destroy(Request $request, Trip $trip, TripPlace $tripPlace): JsonResponse
    {
        Gate::authorize('participate', $trip);
        $this->voteService->remove($tripPlace, $request->user());

        return $this->respond($request, $tripPlace, 'Vote removed successfully.');
    }

    private function respond(Request $request, TripPlace $tripPlace, string $message): JsonResponse
    {
        $tripPlace = $this->tripPlaceService->details($tripPlace, $request->user());

        return $this->success((new TripPlaceResource($tripPlace))->resolve($request), $message);
    }
}
