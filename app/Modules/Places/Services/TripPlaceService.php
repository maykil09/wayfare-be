<?php

namespace App\Modules\Places\Services;

use App\Models\User;
use App\Modules\Itinerary\Models\ItineraryItem;
use App\Modules\Membership\Enums\TripRole;
use App\Modules\Places\Enums\PlaceCategory;
use App\Modules\Places\Enums\PlaceSource;
use App\Modules\Places\Enums\TripPlaceStatus;
use App\Modules\Places\Models\Place;
use App\Modules\Places\Models\TripPlace;
use App\Modules\Trips\Models\Trip;
use App\Modules\Trips\Services\TripService;
use App\Shared\Exceptions\BusinessRuleException;
use App\Shared\Traits\InteractsWithTransactions;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Arr;

class TripPlaceService
{
    use InteractsWithTransactions;

    public function __construct(
        private readonly TripService $tripService,
    ) {}

    /**
     * @param  array{category?: ?string, status?: ?string}  $filters
     * @return Collection<int, TripPlace>
     */
    public function list(Trip $trip, User $viewer, array $filters): Collection
    {
        return $trip->tripPlaces()
            ->withDetailsFor($viewer)
            ->when($filters['status'] ?? null, fn ($query, $status) => $query->where('status', $status))
            ->when($filters['category'] ?? null, fn ($query, $category) => $query->whereRelation('place', 'category', $category))
            ->latest('id')
            ->get();
    }

    public function details(TripPlace $tripPlace, User $viewer): TripPlace
    {
        return TripPlace::query()->withDetailsFor($viewer)->findOrFail($tripPlace->id);
    }

    /**
     * Search results only prefill the form: what the user confirms is what gets saved.
     *
     * @param  array<string, mixed>  $data
     */
    public function add(Trip $trip, User $user, array $data): TripPlace
    {
        return $this->transaction(function () use ($trip, $user, $data): TripPlace {
            $trip = $this->lockEditable($trip->id);

            $attributes = [
                'source' => $data['source'] ?? PlaceSource::Manual->value,
                'external_id' => $data['external_id'] ?? null,
                'name' => $data['name'],
                'address' => $data['address'] ?? null,
                'latitude' => $data['latitude'] ?? null,
                'longitude' => $data['longitude'] ?? null,
            ];

            // Manual places have no id, so only an identical one counts as a duplicate (a double submit).
            $identity = $attributes['external_id'] === null
                ? $attributes
                : Arr::only($attributes, ['source', 'external_id']);

            $existing = $trip->tripPlaces()->whereHas('place', fn ($query) => $query->where($identity))->first();

            if ($existing !== null) {
                throw new BusinessRuleException($existing->status === TripPlaceStatus::Rejected
                    ? 'This place was already suggested and rejected.'
                    : 'This place is already in the trip.', 409);
            }

            $place = Place::query()->create([
                ...$attributes,
                'description' => $data['description'] ?? null,
                'category' => $data['category'] ?? PlaceCategory::Other,
                'created_by' => $user->id,
            ]);

            $tripPlace = $trip->tripPlaces()->create([
                'place_id' => $place->id,
                'added_by' => $user->id,
                'status' => $trip->roleOf($user) === TripRole::Host ? TripPlaceStatus::Approved : TripPlaceStatus::Suggested,
                'notes' => $data['notes'] ?? null,
            ]);

            return $this->details($tripPlace, $user);
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(TripPlace $tripPlace, User $user, array $data): TripPlace
    {
        return $this->transaction(function () use ($tripPlace, $user, $data): TripPlace {
            $trip = $this->lockEditable($tripPlace->trip_id);
            $tripPlace = TripPlace::query()->with('place')->findOrFail($tripPlace->id);
            $this->ensureUndecidedOrHost($trip, $tripPlace, $user);

            if (isset($data['status']) && $data['status'] !== TripPlaceStatus::Approved->value) {
                $this->ensureNotInItinerary($tripPlace);
            }

            $tripPlace->update(Arr::only($data, ['notes', 'status']));
            $tripPlace->place->update(Arr::except($data, ['notes', 'status']));

            return $this->details($tripPlace, $user);
        });
    }

    public function remove(TripPlace $tripPlace, User $user): void
    {
        $this->transaction(function () use ($tripPlace, $user): void {
            $trip = $this->lockEditable($tripPlace->trip_id);
            $tripPlace = TripPlace::query()->with('place')->findOrFail($tripPlace->id);

            $this->ensureUndecidedOrHost($trip, $tripPlace, $user);
            $this->ensureNotInItinerary($tripPlace);

            $tripPlace->delete();

            // The place belongs to this trip alone and may be a private address, so do not keep it.
            $tripPlace->place->delete();
        });
    }

    /**
     * The policy checks this too, but the host may have decided since then.
     */
    private function ensureUndecidedOrHost(Trip $trip, TripPlace $tripPlace, User $user): void
    {
        if ($tripPlace->status !== TripPlaceStatus::Suggested && $trip->roleOf($user) !== TripRole::Host) {
            throw new BusinessRuleException("This place has been {$tripPlace->status->value}, so only the host can change it.");
        }
    }

    private function ensureNotInItinerary(TripPlace $tripPlace): void
    {
        if (ItineraryItem::query()->where('trip_place_id', $tripPlace->id)->exists()) {
            throw new BusinessRuleException('This place is in the itinerary. Remove it from there first.', 409);
        }
    }

    private function lockEditable(int $tripId): Trip
    {
        $trip = $this->tripService->lock($tripId);

        if ($trip->isCompleted()) {
            throw new BusinessRuleException('Places cannot be changed after a trip is completed.');
        }

        return $trip;
    }
}
