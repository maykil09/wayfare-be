<?php

namespace App\Modules\Itinerary\Http\Resources;

use App\Modules\Itinerary\Models\ItineraryItem;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin ItineraryItem
 */
class ItineraryItemResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $place = $this->tripPlace?->place;

        return [
            'id' => $this->id,
            'itinerary_day_id' => $this->itinerary_day_id,
            'title' => $this->title,
            'description' => $this->description,
            'start_time' => $this->start_time,
            'end_time' => $this->end_time,
            'sort_order' => $this->sort_order,
            'place' => $place === null ? null : [
                'trip_place_id' => $this->trip_place_id,
                'name' => $place->name,
                'address' => $place->address,
                'category' => $place->category->value,
                'latitude' => $place->latitude,
                'longitude' => $place->longitude,
            ],
        ];
    }
}
