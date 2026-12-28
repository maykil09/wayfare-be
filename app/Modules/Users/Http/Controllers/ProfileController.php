<?php

namespace App\Modules\Users\Http\Controllers;

use App\Modules\Users\Http\Requests\UpdateProfileRequest;
use App\Modules\Users\Http\Resources\UserResource;
use App\Modules\Users\Services\UserProfileService;
use App\Shared\Http\Controllers\ApiController;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ProfileController extends ApiController
{
    public function __construct(
        private readonly UserProfileService $profileService,
    ) {}

    public function show(Request $request): JsonResponse
    {
        return $this->success(
            (new UserResource($request->user()))->resolve($request),
            'Profile retrieved successfully.',
        );
    }

    public function update(UpdateProfileRequest $request): JsonResponse
    {
        $user = $this->profileService->updateProfile($request->user(), $request->validated());

        return $this->success(
            (new UserResource($user))->resolve($request),
            'Profile updated successfully.',
        );
    }
}
