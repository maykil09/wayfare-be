<?php

namespace Tests\Feature\Authorization;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class AuthorizationFoundationTest extends TestCase
{
    use RefreshDatabase;

    public function test_authorization_failures_use_the_api_error_envelope(): void
    {
        Gate::define('manage-platform', fn (User $user) => false);

        Route::middleware(['api', 'auth:sanctum'])->get('/api/v1/_test/admin', function () {
            Gate::authorize('manage-platform');

            return ['ok' => true];
        });

        Sanctum::actingAs(User::factory()->create());

        $this->getJson('/api/v1/_test/admin')
            ->assertForbidden()
            ->assertJson([
                'success' => false,
                'code' => 'UNAUTHORIZED',
            ]);
    }
}
