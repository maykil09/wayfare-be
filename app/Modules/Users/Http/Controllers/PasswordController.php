<?php

namespace App\Modules\Users\Http\Controllers;

use App\Modules\Users\Http\Requests\UpdatePasswordRequest;
use App\Modules\Users\Services\UserProfileService;
use App\Shared\Http\Controllers\ApiController;
use Illuminate\Http\JsonResponse;

class PasswordController extends ApiController
{
    public function __construct(
        private readonly UserProfileService $profileService,
    ) {}

    public function update(UpdatePasswordRequest $request): JsonResponse
    {
        $this->profileService->updatePassword(
            $request->user(),
            $request->validated('password'),
        );

        return $this->success(null, 'Password updated successfully.');
    }
}
