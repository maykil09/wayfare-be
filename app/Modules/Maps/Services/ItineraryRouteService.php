<?php

namespace App\Modules\Maps\Services;

use App\Modules\Itinerary\Models\ItineraryDay;
use App\Modules\Itinerary\Models\ItineraryItem;
use App\Shared\Contracts\RoutingProvider;
use App\Shared\Exceptions\ExternalApiException;
use Illuminate\Support\Facades\DB;

class ItineraryRouteService
{
    public function __construct(
        private readonly RoutingProvider $routing,
    ) {}

    /**
     * Calculates the driving route through a day's activities in their saved order.
     * Falls back to straight-line distances when no road route is available.
     *
     * @return array<string, mixed>
     */
    public function forDay(ItineraryDay $day): array
    {
        $items = $day->items()->with('tripPlace.place')->get();
        $stops = [];
        $skipped = [];

        foreach ($items as $item) {
            $place = $item->tripPlace?->place;

            if ($place === null || $place->latitude === null || $place->longitude === null) {
                $skipped[] = [
                    'itinerary_item_id' => $item->id,
                    'title' => $item->title,
                    'reason' => 'no_coordinates',
                ];

                continue;
            }

            $stops[] = [
                'item' => $item,
                'latitude' => $place->latitude,
                'longitude' => $place->longitude,
            ];
        }

        if (count($stops) < 2) {
            return [
                'itinerary_day_id' => $day->id,
                'date' => $day->date->toDateString(),
                'mode' => 'driving',
                'fallback' => false,
                'fallback_reason' => null,
                'distance_meters' => 0,
                'duration_seconds' => null,
                'geometry' => null,
                'stops' => array_map(fn (array $stop): array => $this->formatStop($stop), $stops),
                'legs' => [],
                'skipped_items' => $skipped,
            ];
        }

        $waypoints = array_map(fn (array $stop): array => [
            'latitude' => $stop['latitude'],
            'longitude' => $stop['longitude'],
        ], $stops);

        try {
            $route = $this->routing->route($waypoints);
        } catch (ExternalApiException) {
            return $this->straightLineFallback($day, $stops, $skipped, 'provider_unavailable');
        }

        if ($route === null) {
            return $this->straightLineFallback($day, $stops, $skipped, 'no_route');
        }

        return [
            'itinerary_day_id' => $day->id,
            'date' => $day->date->toDateString(),
            'mode' => 'driving',
            'fallback' => false,
            'fallback_reason' => null,
            'distance_meters' => $route['distance_meters'],
            'duration_seconds' => $route['duration_seconds'],
            'geometry' => $route['geometry'],
            'stops' => array_map(
                fn (array $stop, int $index): array => $this->formatStop($stop, $route['waypoints'][$index] ?? null),
                $stops,
                array_keys($stops),
            ),
            'legs' => array_map(fn (array $leg, int $index): array => [
                'from_item_id' => $stops[$index]['item']->id,
                'to_item_id' => $stops[$index + 1]['item']->id,
                'distance_meters' => $leg['distance_meters'],
                'duration_seconds' => $leg['duration_seconds'],
            ], $route['legs'], array_keys($route['legs'])),
            'skipped_items' => $skipped,
        ];
    }

    /**
     * @param  list<array{item: ItineraryItem, latitude: float, longitude: float}>  $stops
     * @param  list<array{itinerary_item_id: int, title: string, reason: string}>  $skipped
     * @return array<string, mixed>
     */
    private function straightLineFallback(ItineraryDay $day, array $stops, array $skipped, string $reason): array
    {
        $legs = [];
        $totalDistance = 0;

        for ($i = 0; $i < count($stops) - 1; $i++) {
            $distance = $this->straightLineMeters($stops[$i], $stops[$i + 1]);
            $totalDistance += $distance;
            $legs[] = [
                'from_item_id' => $stops[$i]['item']->id,
                'to_item_id' => $stops[$i + 1]['item']->id,
                'distance_meters' => $distance,
                'duration_seconds' => null,
            ];
        }

        return [
            'itinerary_day_id' => $day->id,
            'date' => $day->date->toDateString(),
            'mode' => 'driving',
            'fallback' => true,
            'fallback_reason' => $reason,
            'distance_meters' => $totalDistance,
            'duration_seconds' => null,
            'geometry' => [
                'type' => 'LineString',
                'coordinates' => array_map(fn (array $stop): array => [$stop['longitude'], $stop['latitude']], $stops),
            ],
            'stops' => array_map(fn (array $stop): array => $this->formatStop($stop), $stops),
            'legs' => $legs,
            'skipped_items' => $skipped,
        ];
    }

    /**
     * @param  array{item: ItineraryItem, latitude: float, longitude: float}  $stop
     * @param  array{snapped_latitude: float, snapped_longitude: float, snap_distance_meters: int}|null  $snapped
     * @return array<string, mixed>
     */
    private function formatStop(array $stop, ?array $snapped = null): array
    {
        return [
            'itinerary_item_id' => $stop['item']->id,
            'title' => $stop['item']->title,
            'latitude' => $stop['latitude'],
            'longitude' => $stop['longitude'],
            'snap_distance_meters' => $snapped['snap_distance_meters'] ?? null,
        ];
    }

    /**
     * @param  array{latitude: float, longitude: float}  $from
     * @param  array{latitude: float, longitude: float}  $to
     */
    private function straightLineMeters(array $from, array $to): int
    {
        if (DB::getDriverName() === 'pgsql') {
            $result = DB::selectOne(
                'SELECT ST_Distance(
                    ST_SetSRID(ST_MakePoint(?, ?), 4326)::geography,
                    ST_SetSRID(ST_MakePoint(?, ?), 4326)::geography
                ) AS distance',
                [$from['longitude'], $from['latitude'], $to['longitude'], $to['latitude']],
            );

            return (int) round((float) $result->distance);
        }

        // Haversine fallback for the SQLite test database.
        $earthRadius = 6371000.0;
        $dLat = deg2rad($to['latitude'] - $from['latitude']);
        $dLon = deg2rad($to['longitude'] - $from['longitude']);
        $a = sin($dLat / 2) ** 2
            + cos(deg2rad($from['latitude'])) * cos(deg2rad($to['latitude'])) * sin($dLon / 2) ** 2;

        return (int) round(2 * $earthRadius * asin(min(1.0, sqrt($a))));
    }
}
