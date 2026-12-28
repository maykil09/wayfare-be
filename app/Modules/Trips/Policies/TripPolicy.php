<?php

namespace App\Modules\Trips\Policies;

use App\Models\User;
use App\Modules\Membership\Enums\TripRole;
use App\Modules\Trips\Enums\TripVisibility;
use App\Modules\Trips\Models\Trip;
use Illuminate\Auth\Access\Response;

/**
 * Platform admins get no special treatment here: trip roles are separate from platform roles.
 */
class TripPolicy
{
    public function view(User $user, Trip $trip): Response
    {
        return $trip->visibility === TripVisibility::Public || $trip->roleOf($user) !== null
            ? Response::allow()
            : Response::denyAsNotFound();
    }

    /**
     * See and contribute to the trip's private content. Public visibility does not grant this.
     */
    public function participate(User $user, Trip $trip): Response
    {
        return $trip->roleOf($user) !== null ? Response::allow() : $this->deny($user, $trip);
    }

    /**
     * Edit details, move the lifecycle, delete, and manage members and invitations.
     */
    public function manage(User $user, Trip $trip): Response
    {
        return $trip->roleOf($user) === TripRole::Host ? Response::allow() : $this->deny($user, $trip);
    }

    /**
     * Do not reveal that a private trip exists to people who cannot see it.
     */
    private function deny(User $user, Trip $trip): Response
    {
        return $this->view($user, $trip)->allowed()
            ? Response::deny('This action is unauthorized.')
            : Response::denyAsNotFound();
    }
}
