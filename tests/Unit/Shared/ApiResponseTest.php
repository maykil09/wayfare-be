<?php

namespace Tests\Unit\Shared;

use App\Shared\Enums\ErrorCode;
use App\Shared\Helpers\ApiResponse;
use Tests\TestCase;

class ApiResponseTest extends TestCase
{
    public function test_success_payload_matches_the_api_contract(): void
    {
        $response = ApiResponse::success(['id' => 'trip-id'], 'Trip created successfully.', 201);

        $this->assertSame(201, $response->getStatusCode());
        $this->assertSame([
            'success' => true,
            'message' => 'Trip created successfully.',
            'data' => ['id' => 'trip-id'],
        ], $response->getData(true));
    }

    public function test_error_payload_includes_code_and_validation_details(): void
    {
        $response = ApiResponse::error(
            'The given data was invalid.',
            ErrorCode::ValidationError,
            422,
            ['name' => ['The name field is required.']],
        );

        $this->assertSame(422, $response->getStatusCode());
        $this->assertSame([
            'success' => false,
            'message' => 'The given data was invalid.',
            'code' => 'VALIDATION_ERROR',
            'errors' => ['name' => ['The name field is required.']],
        ], $response->getData(true));
    }
}
