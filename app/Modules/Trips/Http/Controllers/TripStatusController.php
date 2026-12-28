<?php

namespace App\Modules\Trips\Http\Controllers;

use App\Modules\Trips\Enums\TripStatus;
use App\Modules\Trips\Http\Requests\ChangeTripStatusRequest;
use App\Modules\Trips\Http\Resources\TripResource;
use App\Modules\Trips\Models\Trip;
use App\Modules\Trips\Services\TripService;
use App\Shared\Http\Controllers\ApiController;
use Illuminate\Http\JsonResponse;

class TripStatusController extends ApiController
{
    public function __invoke(ChangeTripStatusRequest $request, Trip $trip, TripService $tripService): JsonResponse
    {
        $trip = $tripService->changeStatus($trip, $request->enum('status', TripStatus::class));

        return $this->success((new TripResource($trip))->resolve($request), 'Trip status updated successfully.');
    }
}
