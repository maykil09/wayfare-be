<?php

namespace App\Modules\Membership\Policies;

use App\Models\User;
use App\Modules\Membership\Models\TripMember;
use Illuminate\Auth\Access\Response;
use Illuminate\Support\Facades\Gate;

class TripMemberPolicy
{
    /**
     * Hosts can remove anyone; members can only remove themselves (leave).
     */
    public function delete(User $user, TripMember $member): Response
    {
        return $member->user_id === $user->id
            ? Response::allow()
            : Gate::forUser($user)->inspect('manage', $member->trip);
    }
}
