<?php

namespace App\Modules\Media\Policies;

use App\Models\User;
use App\Modules\Media\Models\MediaItem;
use Illuminate\Auth\Access\Response;
use Illuminate\Support\Facades\Gate;

class MediaItemPolicy
{
    /**
     * The host can delete anything; members can delete their own uploads.
     */
    public function delete(User $user, MediaItem $media): Response
    {
        $trip = $media->album->trip;

        return $media->uploaded_by === $user->id && $trip->roleOf($user) !== null
            ? Response::allow()
            : Gate::forUser($user)->inspect('manage', $trip);
    }
}
