<?php

namespace Tests\Feature\Api;

use App\Shared\Enums\ErrorCode;
use App\Shared\Exceptions\BusinessRuleException;
use App\Shared\Exceptions\ExternalApiException;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class ApiExceptionHandlingTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Route::middleware('api')->prefix('api/v1/_test')->group(function (): void {
            Route::get('/unauthenticated', fn () => abort(401));
            Route::get('/forbidden', fn () => abort(403, 'This action is unauthorized.'));
            Route::get('/missing', fn () => abort(404));
            Route::post('/validate', function () {
                request()->validate(['name' => ['required', 'string']]);
            });
            Route::get('/business-rule', function () {
                throw new BusinessRuleException('Trip is already completed.');
            });
            Route::get('/external', function () {
                throw new ExternalApiException('Places provider unavailable.', 502, 'google');
            });
        });
    }

    public function test_unknown_api_route_returns_the_standard_error_envelope(): void
    {
        $this->getJson('/api/v1/does-not-exist')
            ->assertNotFound()
            ->assertJson([
                'success' => false,
                'code' => ErrorCode::NotFound->value,
            ]);
    }

    public function test_unauthenticated_requests_return_the_standard_error_envelope(): void
    {
        $this->getJson('/api/v1/_test/unauthenticated')
            ->assertUnauthorized()
            ->assertJson([
                'success' => false,
                'code' => ErrorCode::Unauthenticated->value,
            ]);
    }

    public function test_forbidden_requests_return_the_standard_error_envelope(): void
    {
        $this->getJson('/api/v1/_test/forbidden')
            ->assertForbidden()
            ->assertJson([
                'success' => false,
                'code' => ErrorCode::Unauthorized->value,
            ]);
    }

    public function test_validation_errors_include_field_details(): void
    {
        $this->postJson('/api/v1/_test/validate', [])
            ->assertUnprocessable()
            ->assertJson([
                'success' => false,
                'code' => ErrorCode::ValidationError->value,
            ])
            ->assertJsonValidationErrors(['name'], 'errors');
    }

    public function test_business_rule_violations_return_the_standard_error_envelope(): void
    {
        $this->getJson('/api/v1/_test/business-rule')
            ->assertUnprocessable()
            ->assertJson([
                'success' => false,
                'message' => 'Trip is already completed.',
                'code' => ErrorCode::BusinessRuleViolation->value,
            ]);
    }

    public function test_external_api_failures_return_the_standard_error_envelope(): void
    {
        $this->getJson('/api/v1/_test/external')
            ->assertStatus(502)
            ->assertJson([
                'success' => false,
                'code' => ErrorCode::ExternalApiError->value,
            ]);
    }
}
