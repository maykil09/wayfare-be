<?php

namespace App\Modules\Identity\Http\Controllers;

use App\Modules\Identity\Http\Requests\ResetPasswordRequest;
use App\Modules\Identity\Services\PasswordResetService;
use App\Shared\Http\Controllers\ApiController;
use Illuminate\Http\JsonResponse;

class ResetPasswordController extends ApiController
{
    public function __construct(
        private readonly PasswordResetService $passwordResetService,
    ) {}

    public function __invoke(ResetPasswordRequest $request): JsonResponse
    {
        $message = $this->passwordResetService->reset($request->only(
            'email',
            'password',
            'password_confirmation',
            'token',
        ));

        return $this->success(null, $message);
    }
}
