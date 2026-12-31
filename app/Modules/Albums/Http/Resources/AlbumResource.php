<?php

namespace App\Modules\Albums\Http\Resources;

use App\Modules\Albums\Models\Album;
use App\Modules\Media\Services\MediaUrlGenerator;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Album
 */
class AlbumResource extends JsonResource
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
            'media_count' => $this->media_items_count ?? $this->mediaItems()->count(),
            'cover_url' => $this->cover === null ? null : app(MediaUrlGenerator::class)->thumbnail($this->cover),
            'created_by' => $this->creator === null ? null : ['id' => $this->creator->id, 'name' => $this->creator->name],
            'created_at' => $this->created_at?->toISOString(),
        ];
    }
}
