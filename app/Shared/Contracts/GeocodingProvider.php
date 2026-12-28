<?php

namespace App\Shared\Contracts;

use App\Shared\Exceptions\ExternalApiException;

/**
 * Finds real-world places by text. Implementations translate their provider's response
 * into this shape, so the rest of the application never sees provider-specific data.
 */
interface GeocodingProvider
{
    /**
     * @param  array{latitude: float, longitude: float}|null  $near  Prefer results around this point.
     * @return list<array{
     *     source: string,
     *     external_id: string,
     *     name: string,
     *     address: ?string,
     *     category: string,
     *     latitude: float,
     *     longitude: float,
     * }>
     *
     * @throws ExternalApiException
     */
    public function search(string $query, ?array $near = null, int $limit = 10): array;
}
