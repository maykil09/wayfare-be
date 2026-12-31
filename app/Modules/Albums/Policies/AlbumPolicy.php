<?php

namespace App\Modules\Albums\Policies;

use App\Models\User;
use App\Modules\Albums\Models\Album;
use Illuminate\Auth\Access\Response;
use Illuminate\Support\Facades\Gate;

class AlbumPolicy
{
    /**
     * The host can manage any album; members can manage the ones they created.
     */
    public function manage(User $user, Album $album): Response
    {
        return $album->created_by === $user->id && $album->trip->roleOf($user) !== null
            ? Response::allow()
            : Gate::forUser($user)->inspect('manage', $album->trip);
    }
}
