<?php

namespace App\Shared\Exceptions;

use App\Shared\Enums\ErrorCode;
use App\Shared\Helpers\ApiResponse;
use Exception;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ExternalApiException extends Exception
{
    public function __construct(
        string $message = 'An external service request failed.',
        protected int $status = 502,
        protected ?string $provider = null,
    ) {
        parent::__construct($message);
    }

    public function status(): int
    {
        return $this->status;
    }

    public function provider(): ?string
    {
        return $this->provider;
    }

    public function render(Request $request): JsonResponse
    {
        return ApiResponse::error(
            $this->getMessage(),
            ErrorCode::ExternalApiError,
            $this->status,
        );
    }
}
