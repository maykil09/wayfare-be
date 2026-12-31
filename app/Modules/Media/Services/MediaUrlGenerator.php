<?php

namespace App\Modules\Media\Services;

use App\Modules\Media\Models\MediaItem;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\HeaderUtils;

/**
 * Creates links that work without a login for one to two hours, so they can be used
 * directly in <img> and <video> tags.
 */
class MediaUrlGenerator
{
    public function __construct(
        private readonly CloudinaryMediaClient $cloudinary,
    ) {}

    public function original(MediaItem $media): string
    {
        return $this->url($media, 'original', $media->storage_path);
    }

    public function thumbnail(MediaItem $media): ?string
    {
        return $media->thumbnail_path === null ? null : $this->url($media, 'thumbnail', $media->thumbnail_path);
    }

    public static function disposition(MediaItem $media): string
    {
        return HeaderUtils::makeDisposition(
            HeaderUtils::DISPOSITION_INLINE,
            str_replace(['/', '\\'], '-', $media->file_name),
            str_replace(['/', '\\', '%'], '-', Str::ascii($media->file_name)),
        );
    }

    private function url(MediaItem $media, string $variant, string $path): string
    {
        if ($media->disk === 'cloudinary') {
            return $this->cloudinary->url($media, $variant);
        }

        if (config("filesystems.disks.{$media->disk}.driver") === 'local') {
            return URL::temporarySignedRoute('media.file', $this->expiresAt(), ['mediaItem' => $media->id, 'variant' => $variant]);
        }

        return Storage::disk($media->disk)->temporaryUrl($path, $this->expiresAt(), [
            'ResponseContentDisposition' => self::disposition($media),
        ]);
    }

    /**
     * Rounded, so a link stays identical for an hour and browsers can cache the file.
     */
    private function expiresAt(): CarbonInterface
    {
        return now()->startOfHour()->addHours(2);
    }
}
