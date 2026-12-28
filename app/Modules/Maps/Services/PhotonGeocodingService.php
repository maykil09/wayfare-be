<?php

namespace App\Modules\Maps\Services;

use App\Modules\Places\Enums\PlaceCategory;
use App\Modules\Places\Enums\PlaceSource;
use App\Shared\Contracts\GeocodingProvider;
use App\Shared\Exceptions\ExternalApiException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Place search backed by Photon, which indexes OpenStreetMap data.
 */
class PhotonGeocodingService implements GeocodingProvider
{
    private const CACHE_SECONDS = 86400;

    public function search(string $query, ?array $near = null, int $limit = 10): array
    {
        $parameters = array_filter([
            'q' => mb_strtolower(trim($query)),
            'limit' => $limit,
            'lang' => config('services.photon.language'),
            // Rounded to about 11 km: precise enough to prefer local results, and lets nearby users share a cache entry.
            'lat' => $near === null ? null : round($near['latitude'], 1),
            'lon' => $near === null ? null : round($near['longitude'], 1),
        ], fn (mixed $value): bool => $value !== null);

        // Failures throw before anything is stored, so only real answers are cached.
        return Cache::remember(
            'geocoding:photon:'.hash('sha256', json_encode($parameters)),
            self::CACHE_SECONDS,
            fn (): array => $this->fetch($parameters),
        );
    }

    /**
     * @param  array<string, mixed>  $parameters
     * @return list<array<string, mixed>>
     */
    private function fetch(array $parameters): array
    {
        try {
            $response = Http::baseUrl(config('services.photon.base_url'))
                ->withUserAgent(config('app.name').' ('.config('app.url').')')
                ->acceptJson()
                ->connectTimeout(3)
                ->timeout(6)
                ->retry(2, 200, fn (Throwable $e): bool => $e instanceof ConnectionException
                    || ($e->response?->serverError() ?? false), throw: false)
                ->get('/api', $parameters);
        } catch (ConnectionException) {
            throw new ExternalApiException('Place search is temporarily unavailable.', 504, 'photon');
        }

        if (! $response->successful() || ! is_array($response->json('features'))) {
            Log::warning('photon.request_failed', ['status' => $response->status()]);

            throw $response->tooManyRequests()
                ? new ExternalApiException('Place search is busy. Please try again shortly.', 503, 'photon')
                : new ExternalApiException('Place search is temporarily unavailable.', 502, 'photon');
        }

        return collect($response->json('features'))
            ->map($this->normalize(...))
            ->filter()
            ->unique('external_id')
            ->values()
            ->all();
    }

    /**
     * @param  array<string, mixed>  $feature
     * @return array<string, mixed>|null
     */
    private function normalize(array $feature): ?array
    {
        $properties = $feature['properties'] ?? [];
        // GeoJSON puts longitude first.
        [$longitude, $latitude] = $feature['geometry']['coordinates'] ?? [null, null];
        $street = trim(($properties['housenumber'] ?? '').' '.($properties['street'] ?? ''));
        $name = $properties['name'] ?? $street;

        if ($latitude === null || $longitude === null || $name === '' || ! isset($properties['osm_type'], $properties['osm_id'])) {
            return null;
        }

        $address = collect([
            $street,
            $properties['district'] ?? null,
            $properties['city'] ?? null,
            $properties['state'] ?? null,
            $properties['country'] ?? null,
        ])->filter()->unique()->implode(', ');

        return [
            'source' => PlaceSource::Photon->value,
            // OpenStreetMap ids are only unique within their type: node, way or relation.
            'external_id' => "{$properties['osm_type']}:{$properties['osm_id']}",
            'name' => $name,
            'address' => $address === '' ? null : $address,
            'category' => $this->category($properties['osm_key'] ?? '', $properties['osm_value'] ?? '')->value,
            'latitude' => (float) $latitude,
            'longitude' => (float) $longitude,
        ];
    }

    private function category(string $key, string $value): PlaceCategory
    {
        return match (true) {
            in_array($value, ['restaurant', 'fast_food', 'food_court'], true) => PlaceCategory::Restaurant,
            $value === 'cafe' => PlaceCategory::Cafe,
            in_array($value, ['beach', 'beach_resort'], true) => PlaceCategory::Beach,
            in_array($value, ['hotel', 'hostel', 'guest_house', 'motel', 'apartment', 'resort', 'chalet', 'camp_site'], true)
                && in_array($key, ['tourism', 'leisure'], true) => PlaceCategory::Accommodation,
            in_array($value, ['theme_park', 'water_park', 'zoo', 'aquarium', 'sports_centre', 'dive_centre'], true) => PlaceCategory::Activity,
            $key === 'historic',
            in_array($value, ['attraction', 'museum', 'gallery', 'viewpoint', 'artwork', 'waterfall', 'park', 'nature_reserve'], true) => PlaceCategory::Attraction,
            default => PlaceCategory::Other,
        };
    }
}
