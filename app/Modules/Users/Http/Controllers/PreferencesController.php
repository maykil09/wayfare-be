<?php

namespace App\Modules\Users\Http\Controllers;

use App\Modules\Users\Http\Requests\UpdatePreferencesRequest;
use App\Modules\Users\Http\Resources\UserResource;
use App\Modules\Users\Services\UserProfileService;
use App\Shared\Http\Controllers\ApiController;
use Illuminate\Http\JsonResponse;

class PreferencesController extends ApiController
{
    public function __construct(
        private readonly UserProfileService $profileService,
    ) {}

    public function update(UpdatePreferencesRequest $request): JsonResponse
    {
        $user = $this->profileService->updatePreferences(
            $request->user(),
            $request->validated(),
        );

        return $this->success(
            (new UserResource($user))->resolve($request),
            'Preferences updated successfully.',
        );
    }
}
