<?php

namespace App\Modules\Places\Policies;

use App\Models\User;
use App\Modules\Membership\Enums\TripRole;
use App\Modules\Places\Enums\TripPlaceStatus;
use App\Modules\Places\Models\TripPlace;
use Illuminate\Auth\Access\Response;
use Illuminate\Support\Facades\Gate;

class TripPlacePolicy
{
    /**
     * The host can edit any entry. Members can edit their own suggestions, but only until the
     * host decides, so an approved place cannot be swapped for another one.
     */
    public function update(User $user, TripPlace $tripPlace): Response
    {
        return $this->ownsOpenSuggestion($user, $tripPlace)
            ? Response::allow()
            : Gate::forUser($user)->inspect('manage', $tripPlace->trip);
    }

    /**
     * Members can withdraw their own suggestion, but only until the host decides.
     */
    public function delete(User $user, TripPlace $tripPlace): Response
    {
        return $this->ownsOpenSuggestion($user, $tripPlace)
            ? Response::allow()
            : Gate::forUser($user)->inspect('manage', $tripPlace->trip);
    }

    private function ownsOpenSuggestion(User $user, TripPlace $tripPlace): bool
    {
        return $tripPlace->added_by === $user->id
            && $tripPlace->status === TripPlaceStatus::Suggested
            && $tripPlace->trip->roleOf($user) === TripRole::Member;
    }
}
