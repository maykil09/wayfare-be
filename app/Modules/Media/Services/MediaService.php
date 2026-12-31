<?php

namespace App\Modules\Media\Services;

use App\Models\User;
use App\Modules\Albums\Models\Album;
use App\Modules\Media\Enums\MediaStatus;
use App\Modules\Media\Enums\MediaType;
use App\Modules\Media\Jobs\DeleteMediaFiles;
use App\Modules\Media\Jobs\ProcessMedia;
use App\Modules\Media\Models\MediaItem;
use App\Modules\Trips\Models\Trip;
use App\Shared\Exceptions\ExternalApiException;
use App\Shared\Traits\InteractsWithTransactions;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;

class MediaService
{
    use InteractsWithTransactions;

    public function __construct(
        private readonly CloudinaryMediaClient $cloudinary,
    ) {}

    /**
     * @param  array{album_id?: ?int, type?: ?string, per_page?: ?int}  $filters
     */
    public function list(Trip $trip, array $filters): LengthAwarePaginator
    {
        return $trip->mediaItems()
            ->with('uploader')
            ->when($filters['album_id'] ?? null, fn ($query, $albumId) => $query->where('media.album_id', $albumId))
            ->when($filters['type'] ?? null, fn ($query, $type) => $query->where('media.media_type', $type))
            ->orderByDesc('media.id')
            ->paginate((int) ($filters['per_page'] ?? 30));
    }

    public function upload(Album $album, User $user, UploadedFile $file): MediaItem
    {
        $disk = config('media.disk');
        // Both come from the file's content; the client's name and type are not trusted.
        $mimeType = $file->getMimeType();
        $mediaType = MediaType::fromMimeType($mimeType);

        if ($disk === 'cloudinary') {
            return $this->uploadToCloudinary($album, $user, $file, $mimeType, $mediaType);
        }

        $path = "media/{$album->trip_id}/".Str::uuid().'.'.MediaType::EXTENSIONS[$mimeType];

        if (Storage::disk($disk)->putFileAs(dirname($path), $file, basename($path)) === false) {
            throw new ExternalApiException('The file could not be stored. Please try again.', 503, 'storage');
        }

        try {
            return $this->transaction(function () use ($album, $user, $file, $disk, $path, $mimeType, $mediaType): MediaItem {
                $media = Album::query()->lockForUpdate()->findOrFail($album->id)->mediaItems()->create([
                    'uploaded_by' => $user->id,
                    'file_name' => $this->cleanName($file),
                    'disk' => $disk,
                    'storage_path' => $path,
                    'mime_type' => $mimeType,
                    'file_size' => $file->getSize(),
                    'media_type' => $mediaType,
                    'status' => MediaStatus::Processing,
                ]);

                ProcessMedia::dispatch($media)->afterCommit();

                return $media;
            });
        } catch (Throwable $e) {
            Storage::disk($disk)->delete($path);

            throw $e;
        }
    }

    private function uploadToCloudinary(
        Album $album,
        User $user,
        UploadedFile $file,
        string $mimeType,
        MediaType $mediaType,
    ): MediaItem {
        $uploaded = $this->cloudinary->upload($file, $album->trip_id, $mediaType, $album->trip->timezone);

        try {
            return $this->transaction(function () use ($album, $user, $file, $mimeType, $mediaType, $uploaded): MediaItem {
                return Album::query()->lockForUpdate()->findOrFail($album->id)->mediaItems()->create([
                    'uploaded_by' => $user->id,
                    'file_name' => $this->cleanName($file),
                    'disk' => 'cloudinary',
                    'storage_path' => $uploaded['storage_path'],
                    'thumbnail_path' => $uploaded['thumbnail_path'],
                    'mime_type' => $mimeType,
                    'file_size' => $file->getSize(),
                    'media_type' => $mediaType,
                    'status' => MediaStatus::Ready,
                    'width' => $uploaded['width'],
                    'height' => $uploaded['height'],
                    'duration_seconds' => $uploaded['duration_seconds'],
                    'taken_at' => $uploaded['taken_at'],
                ]);
            });
        } catch (Throwable $e) {
            try {
                $this->cloudinary->delete($uploaded['storage_path'], $mediaType);
            } catch (Throwable) {
            }

            throw $e;
        }
    }

    public function delete(MediaItem $media): void
    {
        $this->transaction(function () use ($media): void {
            $media->delete();
            $this->deleteFilesAfterCommit($media);
        });
    }

    /**
     * Must be called inside a transaction that holds the album lock.
     */
    public function deleteAllIn(Album $album): void
    {
        $album->mediaItems()->lazyById()->each(function (MediaItem $media): void {
            $media->delete();
            $this->deleteFilesAfterCommit($media);
        });
    }

    /**
     * Catches uploads whose job was lost, so nothing shows as processing forever.
     */
    public function failStuck(): int
    {
        return MediaItem::query()
            ->where('status', MediaStatus::Processing)
            ->where('created_at', '<', now()->subHours(6))
            ->update(['status' => MediaStatus::Failed]);
    }

    private function deleteFilesAfterCommit(MediaItem $media): void
    {
        $paths = $media->disk === 'cloudinary'
            ? [$media->storage_path]
            : [$media->storage_path, $media->expectedThumbnailPath()];

        DeleteMediaFiles::dispatch($media->disk, $paths, $media->media_type)->afterCommit();
    }

    private function cleanName(UploadedFile $file): string
    {
        $name = trim(preg_replace('/[\x00-\x1F\x7F]/', '', mb_scrub($file->getClientOriginalName())));

        return $name === '' ? 'upload' : mb_substr($name, 0, 255);
    }
}
