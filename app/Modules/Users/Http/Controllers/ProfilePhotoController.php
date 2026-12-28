<?php

namespace App\Modules\Users\Http\Controllers;

use App\Modules\Users\Http\Requests\UpdateProfilePhotoRequest;
use App\Modules\Users\Http\Resources\UserResource;
use App\Modules\Users\Services\UserProfileService;
use App\Shared\Http\Controllers\ApiController;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ProfilePhotoController extends ApiController
{
    public function __construct(
        private readonly UserProfileService $profileService,
    ) {}

    public function store(UpdateProfilePhotoRequest $request): JsonResponse
    {
        $user = $this->profileService->updateProfilePhoto(
            $request->user(),
            $request->file('photo'),
        );

        return $this->success(
            (new UserResource($user))->resolve($request),
            'Profile photo updated successfully.',
        );
    }

    public function destroy(Request $request): JsonResponse
    {
        $user = $this->profileService->deleteProfilePhoto($request->user());

        return $this->success(
            (new UserResource($user))->resolve($request),
            'Profile photo removed successfully.',
        );
    }
}
