<?php

namespace App\Modules\Identity\Http\Controllers;

use App\Modules\Identity\Http\Requests\LoginRequest;
use App\Modules\Identity\Services\AuthService;
use App\Modules\Users\Http\Resources\UserResource;
use App\Shared\Http\Controllers\ApiController;
use Illuminate\Http\JsonResponse;

class LoginController extends ApiController
{
    public function __construct(
        private readonly AuthService $authService,
    ) {}

    public function __invoke(LoginRequest $request): JsonResponse
    {
        $user = $this->authService->login($request->validated(), $request);

        return $this->success(
            (new UserResource($user))->resolve($request),
            'Authenticated successfully.',
        );
    }
}
