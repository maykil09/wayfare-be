<?php

namespace App\Shared\Contracts;

use App\Shared\Exceptions\ExternalApiException;

/**
 * Calculates driving routes between ordered waypoints. Implementations translate their
 * provider's response into this shape so the rest of the application stays provider-neutral.
 */
interface RoutingProvider
{
    /**
     * Returns null when the provider cannot find a road route between the waypoints.
     *
     * @param  list<array{latitude: float, longitude: float}>  $waypoints
     * @return array{
     *     distance_meters: int,
     *     duration_seconds: int,
     *     geometry: array{type: string, coordinates: list<list<float>>},
     *     legs: list<array{distance_meters: int, duration_seconds: int}>,
     *     waypoints: list<array{snapped_latitude: float, snapped_longitude: float, snap_distance_meters: int}>,
     * }|null
     *
     * @throws ExternalApiException
     */
    public function route(array $waypoints): ?array;
}
