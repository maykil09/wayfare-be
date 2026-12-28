<?php

namespace App\Modules\Identity\Http\Controllers;

use App\Modules\Users\Http\Resources\UserResource;
use App\Shared\Http\Controllers\ApiController;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class MeController extends ApiController
{
    public function __invoke(Request $request): JsonResponse
    {
        return $this->success(
            (new UserResource($request->user()))->resolve($request),
            'Authenticated user retrieved.',
        );
    }
}
