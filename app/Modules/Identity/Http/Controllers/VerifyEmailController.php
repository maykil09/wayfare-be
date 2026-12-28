<?php

namespace App\Modules\Identity\Http\Controllers;

use App\Models\User;
use App\Shared\Enums\ErrorCode;
use App\Shared\Exceptions\BusinessRuleException;
use App\Shared\Http\Controllers\ApiController;
use Illuminate\Auth\Events\Verified;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class VerifyEmailController extends ApiController
{
    public function __invoke(Request $request, int $id, string $hash): JsonResponse
    {
        $user = User::query()->findOrFail($id);

        if (! hash_equals(sha1($user->getEmailForVerification()), $hash)) {
            throw new BusinessRuleException(
                'Invalid verification link.',
                403,
                ErrorCode::Unauthorized,
            );
        }

        if ($user->hasVerifiedEmail()) {
            return $this->success(null, 'Email address is already verified.');
        }

        if ($user->markEmailAsVerified()) {
            event(new Verified($user));
        }

        return $this->success(null, 'Email address verified successfully.');
    }
}
