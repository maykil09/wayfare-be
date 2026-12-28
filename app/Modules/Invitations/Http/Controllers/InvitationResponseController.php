<?php

namespace App\Modules\Invitations\Http\Controllers;

use App\Modules\Invitations\Http\Resources\ReceivedInvitationResource;
use App\Modules\Invitations\Services\InvitationService;
use App\Modules\Trips\Http\Resources\TripResource;
use App\Shared\Http\Controllers\ApiController;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class InvitationResponseController extends ApiController
{
    public function __construct(
        private readonly InvitationService $invitationService,
    ) {}

    public function show(Request $request, string $token): JsonResponse
    {
        return $this->success(
            (new ReceivedInvitationResource($this->invitationService->findByToken($token)))->resolve($request),
            'Invitation retrieved successfully.',
        );
    }

    public function accept(Request $request, string $token): JsonResponse
    {
        $trip = $this->invitationService->accept($this->invitationService->findByToken($token), $request->user());

        return $this->success((new TripResource($trip))->resolve($request), 'Invitation accepted successfully.');
    }

    public function reject(Request $request, string $token): JsonResponse
    {
        $this->invitationService->reject($this->invitationService->findByToken($token), $request->user());

        return $this->success(null, 'Invitation rejected successfully.');
    }
}
