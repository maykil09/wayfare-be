<?php

namespace App\Modules\Media\Jobs;

use App\Modules\Media\Enums\MediaStatus;
use App\Modules\Media\Exceptions\UnprocessableMediaException;
use App\Modules\Media\Models\MediaItem;
use App\Modules\Media\Services\MediaProcessor;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Throwable;

/**
 * Safe to run more than once: it always writes the same thumbnail to the same path.
 */
class ProcessMedia implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    // Must stay below the queue's retry_after, or a slow job would run twice at once.
    public int $timeout = 60;

    /** @var list<int> */
    public array $backoff = [10, 60];

    public bool $deleteWhenMissingModels = true;

    public function __construct(
        public readonly MediaItem $media,
    ) {
        $this->onQueue('media');
    }

    public function handle(MediaProcessor $processor): void
    {
        try {
            $details = $processor->process($this->media);
        } catch (UnprocessableMediaException $e) {
            Log::warning('media.unprocessable', ['media_id' => $this->media->id, 'reason' => $e->getMessage()]);
            $this->markFailed();

            return;
        }

        $updated = MediaItem::query()->whereKey($this->media->id)->update([...$details, 'status' => MediaStatus::Ready]);

        // Deleted while this was running, so nothing else will clean up the new thumbnail.
        if ($updated === 0) {
            Storage::disk($this->media->disk)->delete($details['thumbnail_path']);
        }
    }

    public function failed(?Throwable $exception): void
    {
        $this->markFailed();
    }

    private function markFailed(): void
    {
        MediaItem::query()->whereKey($this->media->id)->update(['status' => MediaStatus::Failed]);
    }
}
