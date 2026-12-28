<?php

namespace App\Modules\Suggestions\Services;

use App\Models\User;
use App\Modules\Places\Enums\TripPlaceStatus;
use App\Modules\Places\Models\TripPlace;
use App\Modules\Trips\Services\TripService;
use App\Shared\Exceptions\BusinessRuleException;
use App\Shared\Traits\InteractsWithTransactions;

class VoteService
{
    use InteractsWithTransactions;

    public function __construct(
        private readonly TripService $tripService,
    ) {}

    /**
     * Voting again replaces the previous vote.
     */
    public function vote(TripPlace $tripPlace, User $user, int $value): void
    {
        $this->transaction(function () use ($tripPlace, $user, $value): void {
            $this->lockVotable($tripPlace)->votes()->updateOrCreate(['user_id' => $user->id], ['value' => $value]);
        });
    }

    public function remove(TripPlace $tripPlace, User $user): void
    {
        $this->transaction(function () use ($tripPlace, $user): void {
            $this->lockVotable($tripPlace)->votes()->where('user_id', $user->id)->delete();
        });
    }

    private function lockVotable(TripPlace $tripPlace): TripPlace
    {
        $trip = $this->tripService->lock($tripPlace->trip_id);
        $tripPlace = TripPlace::query()->findOrFail($tripPlace->id);

        if ($trip->isCompleted()) {
            throw new BusinessRuleException('Voting is closed because the trip is completed.');
        }

        if ($tripPlace->status === TripPlaceStatus::Rejected) {
            throw new BusinessRuleException('Voting is closed because this place was rejected.');
        }

        return $tripPlace;
    }
}
