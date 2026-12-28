<?php

namespace Tests\Feature\Api;

use Tests\TestCase;

class HealthEndpointTest extends TestCase
{
    public function test_health_endpoint_returns_the_standard_success_envelope(): void
    {
        $response = $this->getJson('/api/v1/health');

        $response->assertJsonStructure([
            'success',
            'message',
            'data' => [
                'status',
                'checks' => ['database', 'redis'],
            ],
        ]);

        $this->assertContains($response->status(), [200, 503]);
        $this->assertTrue($response->json('data.checks.database'));
        $response->assertHeader('X-Request-Id');
    }
}
