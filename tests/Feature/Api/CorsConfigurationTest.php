<?php

namespace Tests\Feature\Api;

use Tests\TestCase;

class CorsConfigurationTest extends TestCase
{
    public function test_frontend_origin_receives_credentialed_cors_headers(): void
    {
        $this->withHeaders([
            'Origin' => 'http://localhost:3000',
        ])->getJson('/api/v1/health')
            ->assertHeader('Access-Control-Allow-Origin', 'http://localhost:3000')
            ->assertHeader('Access-Control-Allow-Credentials', 'true');
    }
}
