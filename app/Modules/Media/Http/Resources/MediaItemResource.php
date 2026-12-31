<?php

namespace App\Modules\Media\Http\Resources;

use App\Modules\Media\Models\MediaItem;
use App\Modules\Media\Services\MediaUrlGenerator;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin MediaItem
 */
class MediaItemResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $urls = app(MediaUrlGenerator::class);

        return [
            'id' => $this->id,
            'album_id' => $this->album_id,
            'type' => $this->media_type->value,
            'status' => $this->status->value,
            'file_name' => $this->file_name,
            'mime_type' => $this->mime_type,
            'file_size' => $this->file_size,
            'width' => $this->width,
            'height' => $this->height,
            'duration_seconds' => $this->duration_seconds,
            'url' => $urls->original($this->resource),
            // Null while processing, or when the file could not be processed.
            'thumbnail_url' => $urls->thumbnail($this->resource),
            'uploaded_by' => $this->uploader === null ? null : ['id' => $this->uploader->id, 'name' => $this->uploader->name],
            'taken_at' => $this->taken_at?->toISOString(),
            'created_at' => $this->created_at?->toISOString(),
        ];
    }
}
