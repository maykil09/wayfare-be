<?php

namespace App\Modules\Membership\Http\Controllers;

use App\Modules\Membership\Http\Requests\UpdateMemberRequest;
use App\Modules\Membership\Http\Resources\TripMemberResource;
use App\Modules\Membership\Models\TripMember;
use App\Modules\Membership\Services\MembershipService;
use App\Modules\Trips\Models\Trip;
use App\Shared\Http\Controllers\ApiController;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class TripMemberController extends ApiController
{
    public function __construct(
        private readonly MembershipService $membershipService,
    ) {}

    public function index(Request $request, Trip $trip): JsonResponse
    {
        Gate::authorize('participate', $trip);

        return $this->success(
            TripMemberResource::collection($trip->members()->with('user')->oldest('id')->get())->resolve($request),
            'Trip members retrieved successfully.',
        );
    }

    public function update(UpdateMemberRequest $request, Trip $trip, TripMember $member): JsonResponse
    {
        $member = $this->membershipService->transferHost($member);

        return $this->success((new TripMemberResource($member))->resolve($request), 'Trip host transferred successfully.');
    }

    public function destroy(Trip $trip, TripMember $member): JsonResponse
    {
        Gate::authorize('delete', $member);
        $this->membershipService->remove($member);

        return $this->success(null, 'Trip member removed successfully.');
    }
}
