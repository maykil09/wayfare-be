<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class SanctumConfigurationTest extends TestCase
{
    use RefreshDatabase;

    public function test_csrf_cookie_endpoint_is_available_for_spa_authentication(): void
    {
        $this->withHeaders([
            'Origin' => 'http://localhost:3000',
            'Referer' => 'http://localhost:3000',
        ])->get('/sanctum/csrf-cookie')
            ->assertNoContent();
    }

    public function test_protected_routes_reject_guests(): void
    {
        Route::middleware(['api', 'auth:sanctum'])
            ->get('/api/v1/_test/protected', fn () => ['ok' => true]);

        $this->getJson('/api/v1/_test/protected')
            ->assertUnauthorized()
            ->assertJson([
                'success' => false,
                'code' => 'UNAUTHENTICATED',
            ]);
    }

    public function test_protected_routes_allow_sanctum_authenticated_users(): void
    {
        Route::middleware(['api', 'auth:sanctum'])
            ->get('/api/v1/_test/protected', fn () => ['ok' => true]);

        Sanctum::actingAs(User::factory()->create());

        $this->getJson('/api/v1/_test/protected')
            ->assertOk()
            ->assertJson(['ok' => true]);
    }
}
