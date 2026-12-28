<?php

namespace App\Modules\Identity\Http\Controllers;

use App\Modules\Identity\Http\Requests\ForgotPasswordRequest;
use App\Modules\Identity\Services\PasswordResetService;
use App\Shared\Http\Controllers\ApiController;
use Illuminate\Http\JsonResponse;

class ForgotPasswordController extends ApiController
{
    public function __construct(
        private readonly PasswordResetService $passwordResetService,
    ) {}

    public function __invoke(ForgotPasswordRequest $request): JsonResponse
    {
        $message = $this->passwordResetService->sendResetLink($request->validated('email'));

        return $this->success(null, $message);
    }
}
