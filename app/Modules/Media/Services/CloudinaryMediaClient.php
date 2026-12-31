<?php

namespace App\Modules\Media\Services;

use App\Modules\Media\Enums\MediaType;
use App\Modules\Media\Models\MediaItem;
use App\Shared\Exceptions\ExternalApiException;
use Carbon\CarbonImmutable;
use Cloudinary\Cloudinary;
use Cloudinary\Transformation\Resize;
use Illuminate\Http\UploadedFile;
use RuntimeException;
use Throwable;

class CloudinaryMediaClient
{
    private ?Cloudinary $client = null;

    /**
     * @return array{storage_path: string, thumbnail_path: string, width: ?int, height: ?int, duration_seconds: ?int, taken_at: ?CarbonImmutable}
     */
    public function upload(UploadedFile $file, int $tripId, MediaType $type, ?string $tripTimezone): array
    {
        $folder = trim((string) config('media.cloudinary.folder', 'wayfare'), '/');
        $publicId = ($folder !== '' ? "{$folder}/" : '')."trips/{$tripId}/".str()->uuid();

        try {
            $result = $this->client()->uploadApi()->upload($file->getRealPath(), [
                'public_id' => $publicId,
                'resource_type' => $type->value,
                'type' => 'authenticated',
                'image_metadata' => $type === MediaType::Image,
            ]);
        } catch (Throwable) {
            throw new ExternalApiException('The file could not be stored. Please try again.', 503, 'cloudinary');
        }

        $storedId = (string) ($result['public_id'] ?? $publicId);

        return [
            'storage_path' => $storedId,
            'thumbnail_path' => $storedId,
            'width' => isset($result['width']) ? (int) $result['width'] : null,
            'height' => isset($result['height']) ? (int) $result['height'] : null,
            'duration_seconds' => isset($result['duration']) ? (int) round((float) $result['duration']) : null,
            'taken_at' => $type === MediaType::Image
                ? $this->takenAt($result['image_metadata'] ?? [], $tripTimezone)
                : null,
        ];
    }

    public function delete(string $publicId, MediaType $type): void
    {
        $result = $this->client()->uploadApi()->destroy($publicId, [
            'resource_type' => $type->value,
            'type' => 'authenticated',
            'invalidate' => true,
        ]);

        if (! in_array($result['result'] ?? null, ['ok', 'not found'], true)) {
            throw new RuntimeException('The Cloudinary asset could not be deleted.');
        }
    }

    public function url(MediaItem $media, string $variant): string
    {
        $asset = $media->media_type === MediaType::Video
            ? $this->client()->video($media->storage_path)
            : $this->client()->image($media->storage_path);

        $asset->deliveryType('authenticated');

        if ($variant === 'thumbnail') {
            $size = (int) config('media.thumbnail_size', 640);
            $asset->resize(Resize::limitFit($size, $size))->format('jpg');
        }

        return (string) $asset->signUrl()->toUrl();
    }

    private function client(): Cloudinary
    {
        if ($this->client !== null) {
            return $this->client;
        }

        $url = config('media.cloudinary.url');

        if (is_string($url) && $url !== '') {
            return $this->client = new Cloudinary($url);
        }

        return $this->client = new Cloudinary([
            'cloud' => [
                'cloud_name' => config('media.cloudinary.cloud_name'),
                'api_key' => config('media.cloudinary.api_key'),
                'api_secret' => config('media.cloudinary.api_secret'),
            ],
            'url' => [
                'secure' => true,
            ],
        ]);
    }

    /**
     * @param  array<string, mixed>  $metadata
     */
    private function takenAt(array $metadata, ?string $tripTimezone): ?CarbonImmutable
    {
        $value = $metadata['DateTimeOriginal'] ?? null;

        if (! is_string($value) || ! preg_match('/^[12]\d{3}:\d{2}:\d{2} \d{2}:\d{2}:\d{2}$/', $value)) {
            return null;
        }

        $offset = $metadata['OffsetTimeOriginal'] ?? null;
        $timezone = is_string($offset) && preg_match('/^[+-]\d{2}:\d{2}$/', $offset) ? $offset : ($tripTimezone ?? 'UTC');

        try {
            return CarbonImmutable::createFromFormat('Y:m:d H:i:s', $value, $timezone)->utc();
        } catch (Throwable) {
            return null;
        }
    }
}
