<?php

namespace App\Modules\Media\Jobs;

use App\Modules\Media\Enums\MediaType;
use App\Modules\Media\Services\CloudinaryMediaClient;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

class DeleteMediaFiles implements ShouldQueue
{
    use Queueable;

    public int $tries = 5;

    /** @var list<int> */
    public array $backoff = [10, 60, 300, 1800];

    /**
     * @param  list<string>  $paths
     */
    public function __construct(
        public readonly string $disk,
        public readonly array $paths,
        public readonly ?MediaType $mediaType = null,
    ) {
        $this->onQueue('media');
    }

    public function handle(CloudinaryMediaClient $cloudinary): void
    {
        if ($this->disk === 'cloudinary') {
            foreach ($this->paths as $publicId) {
                $cloudinary->delete($publicId, $this->mediaType ?? MediaType::Image);
            }

            return;
        }

        // Files that are already gone count as deleted.
        if (! Storage::disk($this->disk)->delete($this->paths)) {
            throw new RuntimeException('Some media files could not be deleted.');
        }
    }
}
