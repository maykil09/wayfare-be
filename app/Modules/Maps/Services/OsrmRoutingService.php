<?php

namespace App\Modules\Maps\Services;

use App\Shared\Contracts\RoutingProvider;
use App\Shared\Exceptions\ExternalApiException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Driving route calculation backed by OSRM (OpenStreetMap data).
 */
class OsrmRoutingService implements RoutingProvider
{
    private const CACHE_SECONDS = 86400;

    public function route(array $waypoints): ?array
    {
        if (count($waypoints) < 2) {
            return null;
        }

        // OSRM expects longitude,latitude pairs separated by semicolons.
        $coordinates = implode(';', array_map(
            fn (array $point): string => round($point['longitude'], 6).','.round($point['latitude'], 6),
            $waypoints,
        ));

        // Failures throw before anything is stored, so only real answers are cached.
        return Cache::remember(
            'routing:osrm:driving:'.hash('sha256', $coordinates),
            self::CACHE_SECONDS,
            fn (): ?array => $this->fetch($coordinates),
        );
    }

    /**
     * @return array<string, mixed>|null
     */
    private function fetch(string $coordinates): ?array
    {
        try {
            $response = Http::baseUrl(config('services.osrm.base_url'))
                ->withUserAgent(config('app.name').' ('.config('app.url').')')
                ->acceptJson()
                ->connectTimeout(3)
                ->timeout(8)
                ->retry(2, 200, fn (Throwable $e): bool => $e instanceof ConnectionException
                    || ($e->response?->serverError() ?? false), throw: false)
                ->get("/route/v1/driving/{$coordinates}", [
                    'overview' => 'full',
                    'geometries' => 'geojson',
                    'steps' => 'false',
                ]);
        } catch (ConnectionException) {
            throw new ExternalApiException('Route calculation is temporarily unavailable.', 504, 'osrm');
        }

        $code = $response->json('code');

        // Outside the map extract or unreachable by road is not a server error.
        if (in_array($code, ['NoRoute', 'NoSegment'], true)) {
            return null;
        }

        if (! $response->successful() || $code !== 'Ok' || ! is_array($response->json('routes.0'))) {
            Log::warning('osrm.request_failed', [
                'status' => $response->status(),
                'osrm_code' => $code,
            ]);

            throw $response->tooManyRequests()
                ? new ExternalApiException('Route calculation is busy. Please try again shortly.', 503, 'osrm')
                : new ExternalApiException('Route calculation is temporarily unavailable.', 502, 'osrm');
        }

        return $this->normalize($response->json());
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    private function normalize(array $payload): array
    {
        $route = $payload['routes'][0];

        return [
            'distance_meters' => (int) round((float) $route['distance']),
            'duration_seconds' => (int) round((float) $route['duration']),
            'geometry' => $route['geometry'],
            'legs' => array_map(fn (array $leg): array => [
                'distance_meters' => (int) round((float) $leg['distance']),
                'duration_seconds' => (int) round((float) $leg['duration']),
            ], $route['legs'] ?? []),
            'waypoints' => array_map(fn (array $waypoint): array => [
                'snapped_longitude' => (float) $waypoint['location'][0],
                'snapped_latitude' => (float) $waypoint['location'][1],
                'snap_distance_meters' => (int) round((float) ($waypoint['distance'] ?? 0)),
            ], $payload['waypoints'] ?? []),
        ];
    }
}
