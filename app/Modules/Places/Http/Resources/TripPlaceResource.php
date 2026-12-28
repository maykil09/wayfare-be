<?php

namespace App\Modules\Places\Http\Resources;

use App\Modules\Places\Models\TripPlace;
use App\Modules\Suggestions\Models\PlaceVote;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\Storage;

/**
 * @mixin TripPlace
 */
class TripPlaceResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'status' => $this->status->value,
            'notes' => $this->notes,
            'added_by' => $this->addedBy === null ? null : ['id' => $this->addedBy->id, 'name' => $this->addedBy->name],
            'votes' => [
                'up' => $this->up_votes,
                'down' => $this->down_votes,
                'total' => $this->voteBalance(),
                'mine' => $this->my_vote,
                'voters' => $this->votes->map(fn (PlaceVote $vote): array => [
                    'user' => [
                        'id' => $vote->user->id,
                        'name' => $vote->user->name,
                        'profile_photo_url' => $vote->user->profile_photo ? Storage::disk('public')->url($vote->user->profile_photo) : null,
                    ],
                    'value' => $vote->value,
                    'voted_at' => $vote->updated_at?->toISOString(),
                ])->values()->all(),
            ],
            'created_at' => $this->created_at?->toISOString(),
            'place' => [
                'id' => $this->place->id,
                'name' => $this->place->name,
                'description' => $this->place->description,
                'address' => $this->place->address,
                'category' => $this->place->category->value,
                'latitude' => $this->place->latitude,
                'longitude' => $this->place->longitude,
                'source' => $this->place->source->value,
                'external_id' => $this->place->external_id,
            ],
        ];
    }
}
