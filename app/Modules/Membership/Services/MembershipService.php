<?php

namespace App\Modules\Membership\Services;

use App\Models\User;
use App\Modules\Membership\Enums\TripRole;
use App\Modules\Membership\Models\TripMember;
use App\Modules\Trips\Models\Trip;
use App\Shared\Exceptions\BusinessRuleException;
use App\Shared\Traits\InteractsWithTransactions;

class MembershipService
{
    use InteractsWithTransactions;

    /**
     * Callers must hold the trip lock when adding to an existing trip.
     */
    public function add(Trip $trip, User $user, TripRole $role = TripRole::Member): TripMember
    {
        if ($trip->isCompleted()) {
            throw new BusinessRuleException('A completed trip cannot accept new participants.');
        }

        if ($trip->roleOf($user) !== null) {
            throw new BusinessRuleException('This user is already a member of the trip.', 409);
        }

        return $trip->members()->create([
            'user_id' => $user->id,
            'role' => $role,
            'joined_at' => now(),
        ]);
    }

    public function remove(TripMember $member): void
    {
        $this->transaction(function () use ($member): void {
            Trip::query()->lockForUpdate()->findOrFail($member->trip_id);
            $member = TripMember::query()->findOrFail($member->id);

            if ($member->role === TripRole::Host) {
                throw new BusinessRuleException('The host cannot leave the trip. Transfer hosting to another member first.');
            }

            $member->delete();
        });
    }

    /**
     * A trip has exactly one host, so promoting a member demotes the current host.
     */
    public function transferHost(TripMember $member): TripMember
    {
        return $this->transaction(function () use ($member): TripMember {
            $trip = Trip::query()->lockForUpdate()->findOrFail($member->trip_id);
            $member = TripMember::query()->findOrFail($member->id);

            if ($member->role === TripRole::Host) {
                throw new BusinessRuleException('This member is already the host.');
            }

            if (! $member->user->isActive()) {
                throw new BusinessRuleException('Hosting can only be transferred to an active account.');
            }

            $trip->members()->where('role', TripRole::Host)->update(['role' => TripRole::Member]);
            $member->update(['role' => TripRole::Host]);

            $trip->host_id = $member->user_id;
            $trip->save();

            return $member;
        });
    }
}
