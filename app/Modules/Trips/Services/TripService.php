<?php

namespace App\Modules\Trips\Services;

use App\Models\User;
use App\Modules\Membership\Enums\TripRole;
use App\Modules\Membership\Models\TripMember;
use App\Modules\Membership\Services\MembershipService;
use App\Modules\Trips\Enums\TripStatus;
use App\Modules\Trips\Models\Trip;
use App\Shared\Exceptions\BusinessRuleException;
use App\Shared\Traits\InteractsWithTransactions;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

class TripService
{
    use InteractsWithTransactions;

    public function __construct(
        private readonly MembershipService $membershipService,
    ) {}

    /**
     * Trips the user belongs to, newest first.
     *
     * @param  array{status?: string, search?: string, per_page?: int}  $filters
     */
    public function listFor(User $user, array $filters): LengthAwarePaginator
    {
        return Trip::query()
            ->whereHas('members', fn ($query) => $query->where('user_id', $user->id))
            ->when($filters['status'] ?? null, fn ($query, $status) => $query->where('status', $status))
            ->when($filters['search'] ?? null, fn ($query, $search) => $query->where(
                fn ($query) => $query
                    ->whereLike('name', "%{$search}%")
                    ->orWhereLike('destination', "%{$search}%"),
            ))
            ->with('host')
            ->withCount('members')
            ->addSelect(['my_role' => TripMember::query()
                ->select('role')
                ->whereColumn('trip_id', 'trips.id')
                ->where('user_id', $user->id)
                ->limit(1),
            ])
            ->latest('id')
            ->paginate((int) ($filters['per_page'] ?? 15));
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function create(User $host, array $data): Trip
    {
        return $this->transaction(function () use ($host, $data): Trip {
            $trip = new Trip($data);
            $trip->host_id = $host->id;
            $trip->status = TripStatus::Planning;
            $trip->save();

            $this->membershipService->add($trip, $host, TripRole::Host);

            return $trip->refresh();
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(Trip $trip, array $data): Trip
    {
        return $this->transaction(function () use ($trip, $data): Trip {
            $trip = $this->lock($trip->id);

            // Visibility is a privacy setting rather than planning, so it stays editable.
            if ($trip->isCompleted() && array_diff(array_keys($data), ['visibility']) !== []) {
                throw new BusinessRuleException('A completed trip can no longer be edited.');
            }

            $trip->update($data);

            return $trip;
        });
    }

    public function changeStatus(Trip $trip, TripStatus $status): Trip
    {
        return $this->transaction(function () use ($trip, $status): Trip {
            $trip = $this->lock($trip->id);

            if ($trip->status->next() !== $status) {
                throw new BusinessRuleException(
                    "A trip cannot move from {$trip->status->value} to {$status->value}.",
                );
            }

            $trip->status = $status;
            $trip->save();

            return $trip;
        });
    }

    /**
     * Archives the trip (soft delete); the data stays recoverable.
     */
    public function delete(Trip $trip): void
    {
        $trip->delete();
    }

    /**
     * Must be called inside a transaction. Every write that depends on trip status or
     * membership locks the trip first, so those rules cannot race with each other.
     */
    public function lock(int $tripId): Trip
    {
        return Trip::query()->lockForUpdate()->findOrFail($tripId);
    }
}
