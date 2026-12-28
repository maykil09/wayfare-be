<?php

namespace App\Shared\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Redis;
use Throwable;

class HealthController extends ApiController
{
    public function __invoke(): JsonResponse
    {
        $checks = [
            'database' => $this->databaseIsReachable(),
            'redis' => $this->redisIsReachable(),
        ];

        $healthy = ! in_array(false, $checks, true);

        return $this->success(
            [
                'status' => $healthy ? 'ok' : 'degraded',
                'checks' => $checks,
            ],
            $healthy ? 'Wayfare API is healthy.' : 'Wayfare API is degraded.',
            $healthy ? 200 : 503,
        );
    }

    private function databaseIsReachable(): bool
    {
        try {
            DB::connection()->getPdo();

            return true;
        } catch (Throwable) {
            return false;
        }
    }

    private function redisIsReachable(): bool
    {
        try {
            Redis::connection()->ping();

            return true;
        } catch (Throwable) {
            return false;
        }
    }
}
