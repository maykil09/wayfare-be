<?php

namespace App\Modules\Media\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Media\Models\MediaItem;
use App\Modules\Media\Services\MediaUrlGenerator;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Serves files from the local disk. Access was checked when the signed URL was created.
 */
class MediaFileController extends Controller
{
    public function __invoke(int $mediaItem, string $variant): BinaryFileResponse
    {
        $media = MediaItem::query()->whereHas('album.trip')->findOrFail($mediaItem);
        $path = $variant === 'thumbnail' ? $media->thumbnail_path : $media->storage_path;

        abort_unless($path !== null && Storage::disk($media->disk)->exists($path), 404);

        // Supports range requests, which browsers need to seek in videos.
        return response()->file(Storage::disk($media->disk)->path($path), [
            'Content-Type' => $variant === 'thumbnail' ? 'image/jpeg' : $media->mime_type,
            'Content-Disposition' => MediaUrlGenerator::disposition($media),
            'Cache-Control' => 'private, max-age=3600',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
