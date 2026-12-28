<?php

namespace App\Modules\Identity\Http\Controllers;

use App\Modules\Identity\Http\Requests\RegisterRequest;
use App\Modules\Identity\Services\AuthService;
use App\Modules\Users\Http\Resources\UserResource;
use App\Shared\Http\Controllers\ApiController;
use Illuminate\Http\JsonResponse;

class RegisterController extends ApiController
{
    public function __construct(
        private readonly AuthService $authService,
    ) {}

    public function __invoke(RegisterRequest $request): JsonResponse
    {
        $user = $this->authService->register($request->validated(), $request);

        return $this->success(
            (new UserResource($user))->resolve($request),
            'Registration successful.',
            201,
        );
    }
}
