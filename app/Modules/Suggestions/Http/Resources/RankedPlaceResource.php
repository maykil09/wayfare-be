<?php

namespace App\Modules\Suggestions\Http\Resources;

use App\Modules\Places\Http\Resources\TripPlaceResource;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class RankedPlaceResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            ...(new TripPlaceResource($this->resource['trip_place']))->resolve($request),
            'ranking' => [
                'rank' => $this->resource['rank'],
                'score' => $this->resource['score'],
                'components' => array_map(fn (float $score): float => round($score, 4), $this->resource['components']),
                'distance_meters' => $this->resource['distance_meters'],
            ],
        ];
    }
}
