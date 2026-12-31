<?php

namespace App\Modules\Media\Models;

use App\Models\User;
use App\Modules\Albums\Models\Album;
use App\Modules\Media\Enums\MediaStatus;
use App\Modules\Media\Enums\MediaType;
use App\Modules\Media\Policies\MediaItemPolicy;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Attributes\UsePolicy;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Table('media')]
#[Fillable(['uploaded_by', 'file_name', 'disk', 'storage_path', 'thumbnail_path', 'mime_type', 'file_size', 'media_type', 'status', 'width', 'height', 'duration_seconds', 'taken_at'])]
#[UsePolicy(MediaItemPolicy::class)]
class MediaItem extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'media_type' => MediaType::class,
            'status' => MediaStatus::class,
            'taken_at' => 'datetime',
        ];
    }

    public function album(): BelongsTo
    {
        return $this->belongsTo(Album::class);
    }

    public function uploader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }

    /**
     * Predictable, so cleanup can find a thumbnail that was never recorded.
     */
    public function expectedThumbnailPath(): string
    {
        return preg_replace('/\.[a-z0-9]+$/', '', $this->storage_path).'_thumb.jpg';
    }
}
