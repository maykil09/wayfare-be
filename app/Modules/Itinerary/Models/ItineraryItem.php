<?php

namespace App\Modules\Itinerary\Models;

use App\Modules\Places\Models\TripPlace;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['itinerary_day_id', 'trip_place_id', 'title', 'description', 'start_time', 'end_time', 'sort_order', 'created_by'])]
class ItineraryItem extends Model
{
    public function day(): BelongsTo
    {
        return $this->belongsTo(ItineraryDay::class, 'itinerary_day_id');
    }

    public function tripPlace(): BelongsTo
    {
        return $this->belongsTo(TripPlace::class);
    }

    protected function startTime(): Attribute
    {
        return $this->clockTime();
    }

    protected function endTime(): Attribute
    {
        return $this->clockTime();
    }

    /**
     * PostgreSQL returns seconds; the API works in HH:MM.
     */
    private function clockTime(): Attribute
    {
        return Attribute::get(fn (?string $value): ?string => $value === null ? null : substr($value, 0, 5));
    }
}
