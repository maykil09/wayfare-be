<?php

namespace App\Modules\Invitations\Http\Controllers;

use App\Modules\Invitations\Http\Resources\ReceivedInvitationResource;
use App\Modules\Invitations\Services\InvitationService;
use App\Modules\Trips\Http\Resources\TripResource;
use App\Shared\Http\Controllers\ApiController;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Invitations addressed to the signed-in user's verified email, without needing the link.
 */
class ReceivedInvitationController extends ApiController
{
    public function __construct(
        private readonly InvitationService $invitationService,
    ) {}

    public function index(Request $request): JsonResponse
    {
        return $this->success(
            ReceivedInvitationResource::collection($this->invitationService->pendingFor($request->user()))->resolve($request),
            'Invitations retrieved successfully.',
        );
    }

    public function accept(Request $request, int $invitation): JsonResponse
    {
        $user = $request->user();
        $trip = $this->invitationService->accept($this->invitationService->findReceived($user, $invitation), $user);

        return $this->success((new TripResource($trip))->resolve($request), 'Invitation accepted successfully.');
    }

    public function reject(Request $request, int $invitation): JsonResponse
    {
        $user = $request->user();
        $this->invitationService->reject($this->invitationService->findReceived($user, $invitation), $user);

        return $this->success(null, 'Invitation rejected successfully.');
    }
}
