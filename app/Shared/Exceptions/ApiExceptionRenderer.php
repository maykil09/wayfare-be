<?php

namespace App\Shared\Exceptions;

use App\Shared\Enums\ErrorCode;
use App\Shared\Helpers\ApiResponse;
use App\Shared\Logging\RedactSensitiveContextProcessor;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Session\TokenMismatchException;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\HttpKernel\Exception\TooManyRequestsHttpException;
use Throwable;

class ApiExceptionRenderer
{
    public function render(Throwable $exception, Request $request): JsonResponse
    {
        [$message, $code, $status, $errors] = $this->map($exception);

        $this->log($exception, $request, $status, $code);

        return ApiResponse::error($message, $code, $status, $errors);
    }

    /**
     * @return array{0: string, 1: ErrorCode, 2: int, 3: mixed}
     */
    private function map(Throwable $exception): array
    {
        return match (true) {
            $exception instanceof ValidationException => [
                'The given data was invalid.',
                ErrorCode::ValidationError,
                422,
                $exception->errors(),
            ],
            $exception instanceof AuthenticationException => [
                'Unauthenticated.',
                ErrorCode::Unauthenticated,
                401,
                null,
            ],
            $exception instanceof AuthorizationException => [
                $exception->getMessage() !== '' ? $exception->getMessage() : 'This action is unauthorized.',
                ErrorCode::Unauthorized,
                403,
                null,
            ],
            $exception instanceof ModelNotFoundException, $exception instanceof NotFoundHttpException => [
                'Resource not found.',
                ErrorCode::NotFound,
                404,
                null,
            ],
            $exception instanceof BusinessRuleException => [
                $exception->getMessage(),
                $exception->errorCode(),
                $exception->status(),
                null,
            ],
            $exception instanceof ExternalApiException => [
                $exception->getMessage(),
                ErrorCode::ExternalApiError,
                $exception->status(),
                null,
            ],
            $exception instanceof QueryException => [
                'A database error occurred.',
                ErrorCode::DatabaseError,
                500,
                null,
            ],
            $exception instanceof TooManyRequestsHttpException => [
                'Too many requests.',
                ErrorCode::TooManyRequests,
                429,
                null,
            ],
            $exception instanceof TokenMismatchException => [
                'CSRF token mismatch.',
                ErrorCode::CsrfMismatch,
                419,
                null,
            ],
            $exception instanceof HttpExceptionInterface => [
                $exception->getMessage() !== '' ? $exception->getMessage() : 'Request failed.',
                $this->httpErrorCode($exception->getStatusCode()),
                $exception->getStatusCode(),
                null,
            ],
            default => [
                config('app.debug') ? $exception->getMessage() : 'An unexpected server error occurred.',
                ErrorCode::ServerError,
                500,
                null,
            ],
        };
    }

    private function httpErrorCode(int $status): ErrorCode
    {
        return match ($status) {
            401 => ErrorCode::Unauthenticated,
            403 => ErrorCode::Unauthorized,
            404 => ErrorCode::NotFound,
            419 => ErrorCode::CsrfMismatch,
            413, 422 => ErrorCode::ValidationError,
            429 => ErrorCode::TooManyRequests,
            default => ErrorCode::ServerError,
        };
    }

    private function log(Throwable $exception, Request $request, int $status, ErrorCode $code): void
    {
        if ($status < 500 && ! $exception instanceof QueryException) {
            return;
        }

        $trip = $request->route('trip');

        $context = (new RedactSensitiveContextProcessor)->redact([
            'request_id' => $request->attributes->get('request_id'),
            'user_id' => $request->user()?->id,
            'trip_id' => $trip instanceof Model ? $trip->getKey() : $trip,
            'module' => $request->segment(3),
            'operation' => $request->method().' '.($request->route()?->uri() ?? $request->path()),
            'code' => $code->value,
            'exception' => $exception::class,
            'message' => $exception->getMessage(),
        ]);

        Log::error('api.exception', $context);
    }
}
