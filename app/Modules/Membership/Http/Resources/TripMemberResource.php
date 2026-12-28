<?php

namespace App\Modules\Membership\Http\Resources;

use App\Modules\Membership\Models\TripMember;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\Storage;

/**
 * @mixin TripMember
 */
class TripMemberResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $photo = $this->user->profile_photo;

        return [
            'id' => $this->id,
            'role' => $this->role->value,
            'joined_at' => $this->joined_at->toISOString(),
            'user' => [
                'id' => $this->user->id,
                'name' => $this->user->name,
                'profile_photo_url' => $photo ? Storage::disk('public')->url($photo) : null,
            ],
        ];
    }
}
