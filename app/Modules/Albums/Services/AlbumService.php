<?php

namespace App\Modules\Albums\Services;

use App\Models\User;
use App\Modules\Albums\Models\Album;
use App\Modules\Media\Services\MediaService;
use App\Modules\Membership\Enums\TripRole;
use App\Modules\Trips\Models\Trip;
use App\Shared\Enums\ErrorCode;
use App\Shared\Exceptions\BusinessRuleException;
use App\Shared\Traits\InteractsWithTransactions;
use Illuminate\Database\Eloquent\Collection;

/**
 * Albums hold memories rather than plans, so they stay editable after a trip is completed.
 */
class AlbumService
{
    use InteractsWithTransactions;

    public function __construct(
        private readonly MediaService $mediaService,
    ) {}

    /**
     * @return Collection<int, Album>
     */
    public function list(Trip $trip): Collection
    {
        return $trip->albums()->with(['creator', 'cover'])->withCount('mediaItems')->latest('id')->get();
    }

    /**
     * @param  array{name: string, description?: ?string}  $data
     */
    public function create(Trip $trip, User $user, array $data): Album
    {
        return $trip->albums()->create([...$data, 'created_by' => $user->id]);
    }

    /**
     * @param  array{name?: string, description?: ?string}  $data
     */
    public function update(Album $album, array $data): Album
    {
        $album->update($data);

        return $album;
    }

    public function delete(Album $album, User $user): void
    {
        $this->transaction(function () use ($album, $user): void {
            // Uploads lock the album too, so none can slip in unnoticed.
            $album = Album::query()->lockForUpdate()->findOrFail($album->id);

            $hasOthersMedia = $album->mediaItems()
                ->where(fn ($query) => $query->whereNull('uploaded_by')->orWhere('uploaded_by', '!=', $user->id))
                ->exists();

            if ($hasOthersMedia && $album->trip->roleOf($user) !== TripRole::Host) {
                throw new BusinessRuleException(
                    'This album contains uploads from other members, so only the host can delete it.',
                    403,
                    ErrorCode::Unauthorized,
                );
            }

            $this->mediaService->deleteAllIn($album);
            $album->delete();
        });
    }
}
