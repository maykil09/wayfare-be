<?php

namespace App\Modules\Itinerary\Http\Resources;

use App\Modules\Itinerary\Models\ItineraryDay;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin ItineraryDay
 */
class ItineraryDayResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'date' => $this->date->toDateString(),
            'title' => $this->title,
            'notes' => $this->notes,
            // Happens when the trip's dates change after the day was planned.
            'outside_trip_dates' => ! $this->trip->includesDate($this->date->toDateString()),
            'items' => ItineraryItemResource::collection($this->items)->resolve($request),
        ];
    }
}
