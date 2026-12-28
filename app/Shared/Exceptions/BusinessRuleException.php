<?php

namespace App\Shared\Exceptions;

use App\Shared\Enums\ErrorCode;
use App\Shared\Helpers\ApiResponse;
use Exception;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class BusinessRuleException extends Exception
{
    public function __construct(
        string $message,
        protected int $status = 422,
        protected ErrorCode $errorCode = ErrorCode::BusinessRuleViolation,
    ) {
        parent::__construct($message);
    }

    public function status(): int
    {
        return $this->status;
    }

    public function errorCode(): ErrorCode
    {
        return $this->errorCode;
    }

    public function render(Request $request): JsonResponse
    {
        return ApiResponse::error(
            $this->getMessage(),
            $this->errorCode,
            $this->status,
        );
    }
}
