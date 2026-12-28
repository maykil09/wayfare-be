<?php

namespace App\Modules\Invitations\Http\Controllers;

use App\Modules\Invitations\Http\Requests\StoreInvitationRequest;
use App\Modules\Invitations\Http\Resources\TripInvitationResource;
use App\Modules\Invitations\Models\TripInvitation;
use App\Modules\Invitations\Services\InvitationService;
use App\Modules\Trips\Models\Trip;
use App\Shared\Http\Controllers\ApiController;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class TripInvitationController extends ApiController
{
    public function __construct(
        private readonly InvitationService $invitationService,
    ) {}

    public function index(Request $request, Trip $trip): JsonResponse
    {
        Gate::authorize('manage', $trip);

        return $this->success(
            TripInvitationResource::collection($trip->invitations()->latest('id')->get())->resolve($request),
            'Invitations retrieved successfully.',
        );
    }

    public function store(StoreInvitationRequest $request, Trip $trip): JsonResponse
    {
        [$invitation, $token] = $this->invitationService->invite($trip, $request->user(), $request->validated('email'));

        return $this->success($this->withLink($request, $invitation, $token), 'Invitation sent successfully.', 201);
    }

    public function resend(Request $request, Trip $trip, TripInvitation $invitation): JsonResponse
    {
        Gate::authorize('manage', $trip);
        [$invitation, $token] = $this->invitationService->resend($invitation);

        return $this->success($this->withLink($request, $invitation, $token), 'Invitation resent successfully.');
    }

    public function destroy(Request $request, Trip $trip, TripInvitation $invitation): JsonResponse
    {
        Gate::authorize('manage', $trip);
        $invitation = $this->invitationService->revoke($invitation);

        return $this->success((new TripInvitationResource($invitation))->resolve($request), 'Invitation revoked successfully.');
    }

    /**
     * The link is only available here, right after its token is generated.
     *
     * @return array<string, mixed>
     */
    private function withLink(Request $request, TripInvitation $invitation, string $token): array
    {
        return (new TripInvitationResource($invitation))->resolve($request)
            + ['invite_url' => InvitationService::url($token)];
    }
}
