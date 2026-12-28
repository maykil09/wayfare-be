<?php

namespace App\Modules\Trips\Http\Resources;

use App\Modules\Trips\Models\Trip;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Trip
 */
class TripResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'description' => $this->description,
            'destination' => $this->destination,
            'start_date' => $this->start_date?->toDateString(),
            'end_date' => $this->end_date?->toDateString(),
            'timezone' => $this->timezone,
            'status' => $this->status->value,
            'visibility' => $this->visibility->value,
            'host' => ['id' => $this->host->id, 'name' => $this->host->name],
            'members_count' => $this->members_count ?? $this->members()->count(),
            // Null when viewing a public trip without being a member.
            'my_role' => array_key_exists('my_role', $this->resource->getAttributes())
                ? $this->my_role
                : $this->roleOf($request->user())?->value,
            'created_at' => $this->created_at?->toISOString(),
            'updated_at' => $this->updated_at?->toISOString(),
        ];
    }
}
