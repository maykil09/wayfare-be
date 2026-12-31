<?php

namespace App\Modules\Albums\Models;

use App\Models\User;
use App\Modules\Albums\Policies\AlbumPolicy;
use App\Modules\Media\Models\MediaItem;
use App\Modules\Trips\Models\Trip;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\UsePolicy;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

#[Fillable(['name', 'description', 'created_by'])]
#[UsePolicy(AlbumPolicy::class)]
class Album extends Model
{
    public function trip(): BelongsTo
    {
        return $this->belongsTo(Trip::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function mediaItems(): HasMany
    {
        return $this->hasMany(MediaItem::class);
    }

    /**
     * The newest item that has a thumbnail.
     */
    public function cover(): HasOne
    {
        return $this->hasOne(MediaItem::class)
            ->ofMany(['id' => 'max'], fn ($query) => $query->whereNotNull('thumbnail_path'));
    }
}
