<?php

namespace App\Modules\Media\Services;

use App\Modules\Media\Enums\MediaType;
use App\Modules\Media\Exceptions\UnprocessableMediaException;
use App\Modules\Media\Models\MediaItem;
use Carbon\CarbonImmutable;
use GdImage;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Throwable;

/**
 * Creates the thumbnail and reads the metadata. Originals are never modified.
 */
class MediaProcessor
{
    /**
     * @return array{thumbnail_path: string, width: int, height: int, duration_seconds: ?int, taken_at: ?CarbonImmutable}
     */
    public function process(MediaItem $media): array
    {
        $source = tempnam(sys_get_temp_dir(), 'media');
        $thumbnail = tempnam(sys_get_temp_dir(), 'thumb');

        try {
            $this->download($media, $source);

            $details = $media->media_type === MediaType::Video
                ? $this->processVideo($source, $thumbnail)
                : $this->processImage($media, $source, $thumbnail);

            $path = $media->expectedThumbnailPath();

            if (Storage::disk($media->disk)->put($path, file_get_contents($thumbnail)) === false) {
                throw new RuntimeException('The thumbnail could not be stored.');
            }

            return [...$details, 'thumbnail_path' => $path];
        } finally {
            @unlink($source);
            @unlink($thumbnail);
        }
    }

    private function download(MediaItem $media, string $target): void
    {
        $stream = Storage::disk($media->disk)->readStream($media->storage_path)
            ?? throw new RuntimeException('The original file could not be read.');

        file_put_contents($target, $stream);
        fclose($stream);
    }

    /**
     * @return array<string, mixed>
     */
    private function processImage(MediaItem $media, string $source, string $thumbnail): array
    {
        $image = @imagecreatefromstring(file_get_contents($source));

        if ($image === false) {
            throw new UnprocessableMediaException('The image could not be decoded.');
        }

        $exif = $media->mime_type === 'image/jpeg' ? (@exif_read_data($source) ?: []) : [];
        [$width, $height] = [imagesx($image), imagesy($image)];
        $orientation = (int) ($exif['Orientation'] ?? 1);

        // Shrunk before rotating, so a large photo is never held in memory twice.
        $small = $this->orient($this->shrink($image, $width, $height), $orientation);
        imagejpeg($small, $thumbnail, 80);

        return [
            // Phones often store portrait photos sideways, with a flag saying to turn them.
            'width' => $orientation >= 5 ? $height : $width,
            'height' => $orientation >= 5 ? $width : $height,
            'duration_seconds' => null,
            'taken_at' => $this->takenAt($exif, $media->album->trip->timezone),
        ];
    }

    private function shrink(GdImage $image, int $width, int $height): GdImage
    {
        $scale = min(1, config('media.thumbnail_size') / max($width, $height));
        $small = imagecreatetruecolor(max(1, (int) round($width * $scale)), max(1, (int) round($height * $scale)));

        // JPEG has no transparency; without this, transparent areas would turn black.
        imagefill($small, 0, 0, imagecolorallocate($small, 255, 255, 255));
        imagecopyresampled($small, $image, 0, 0, 0, 0, imagesx($small), imagesy($small), $width, $height);

        return $small;
    }

    private function orient(GdImage $image, int $orientation): GdImage
    {
        if (in_array($orientation, [2, 4, 5, 7], true)) {
            imageflip($image, $orientation === 4 ? IMG_FLIP_VERTICAL : IMG_FLIP_HORIZONTAL);
        }

        // imagerotate() turns counter-clockwise.
        $angle = match ($orientation) {
            3 => 180,
            5, 8 => 90,
            6, 7 => 270,
            default => 0,
        };

        return $angle === 0 ? $image : imagerotate($image, $angle, 0);
    }

    /**
     * Cameras record local time, usually without saying which timezone.
     *
     * @param  array<string, mixed>  $exif
     */
    private function takenAt(array $exif, ?string $tripTimezone): ?CarbonImmutable
    {
        $value = $exif['DateTimeOriginal'] ?? null;

        if (! is_string($value) || ! preg_match('/^[12]\d{3}:\d{2}:\d{2} \d{2}:\d{2}:\d{2}$/', $value)) {
            return null;
        }

        $offset = $exif['OffsetTimeOriginal'] ?? $exif['UndefinedTag:0x9011'] ?? null;
        $timezone = is_string($offset) && preg_match('/^[+-]\d{2}:\d{2}$/', $offset) ? $offset : ($tripTimezone ?? 'UTC');

        try {
            return CarbonImmutable::createFromFormat('Y:m:d H:i:s', $value, $timezone)->utc();
        } catch (Throwable) {
            return null;
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function processVideo(string $source, string $thumbnail): array
    {
        // "file" only: a crafted video must not be able to make ffmpeg fetch URLs.
        $probe = Process::timeout(15)->run([
            'ffprobe', '-v', 'error', '-protocol_whitelist', 'file', '-select_streams', 'v:0',
            '-show_entries', 'stream=width,height:stream_side_data=rotation:format=duration', '-of', 'json', $source,
        ]);
        $details = json_decode($probe->output(), true);
        $stream = $details['streams'][0] ?? null;

        if ($probe->failed() || ! isset($stream['width'], $stream['height'])) {
            throw new UnprocessableMediaException('The video could not be read.');
        }

        $duration = (float) ($details['format']['duration'] ?? 0);
        $size = config('media.thumbnail_size');
        // The first frame is often black, so look a second in when there is one.
        $frame = Process::timeout(30)->run([
            'ffmpeg', '-v', 'error', '-y', '-protocol_whitelist', 'file', '-ss', (string) min(1, $duration / 2), '-i', $source,
            '-frames:v', '1', '-vf', "scale=w=min(iw\\,{$size}):h=min(ih\\,{$size}):force_original_aspect_ratio=decrease", '-f', 'image2', '-c:v', 'mjpeg', $thumbnail,
        ]);

        if ($frame->failed() || filesize($thumbnail) === 0) {
            throw new UnprocessableMediaException('No frame could be read from the video.');
        }

        $rotation = (int) (collect($stream['side_data_list'] ?? [])->pluck('rotation')->filter()->first() ?? 0);
        $sideways = abs($rotation) % 180 === 90;

        return [
            'width' => $sideways ? $stream['height'] : $stream['width'],
            'height' => $sideways ? $stream['width'] : $stream['height'],
            'duration_seconds' => (int) round($duration),
            'taken_at' => null,
        ];
    }
}
