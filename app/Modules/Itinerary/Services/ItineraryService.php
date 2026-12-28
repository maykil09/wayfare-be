<?php

namespace App\Modules\Itinerary\Services;

use App\Models\User;
use App\Modules\Itinerary\Models\ItineraryDay;
use App\Modules\Itinerary\Models\ItineraryItem;
use App\Modules\Places\Enums\TripPlaceStatus;
use App\Modules\Places\Models\TripPlace;
use App\Modules\Trips\Models\Trip;
use App\Modules\Trips\Services\TripService;
use App\Shared\Exceptions\BusinessRuleException;
use App\Shared\Traits\InteractsWithTransactions;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Validation\ValidationException;

class ItineraryService
{
    use InteractsWithTransactions;

    public function __construct(
        private readonly TripService $tripService,
    ) {}

    /**
     * @return Collection<int, ItineraryDay>
     */
    public function days(Trip $trip, ?string $date = null): Collection
    {
        return $trip->itineraryDays()
            ->with(['trip', 'items.tripPlace.place'])
            ->when($date, fn ($query) => $query->whereDate('date', $date))
            ->orderBy('date')
            ->get();
    }

    /**
     * @param  array{date: string, title?: ?string, notes?: ?string}  $data
     */
    public function addDay(Trip $trip, array $data): ItineraryDay
    {
        return $this->transaction(function () use ($trip, $data): ItineraryDay {
            $trip = $this->lockEditable($trip->id);
            $this->ensureDateAvailable($trip, $data['date']);

            return $trip->itineraryDays()->create($data);
        });
    }

    /**
     * @param  array{date?: string, title?: ?string, notes?: ?string}  $data
     */
    public function updateDay(ItineraryDay $day, array $data): ItineraryDay
    {
        return $this->transaction(function () use ($day, $data): ItineraryDay {
            $trip = $this->lockEditable($day->trip_id);
            $day = ItineraryDay::query()->findOrFail($day->id);

            // An unchanged date is fine even if the trip's dates have since moved away from it.
            if (isset($data['date']) && $data['date'] !== $day->date->toDateString()) {
                $this->ensureDateAvailable($trip, $data['date']);
            }

            $day->update($data);

            return $day;
        });
    }

    public function removeDay(ItineraryDay $day): void
    {
        $this->transaction(function () use ($day): void {
            $this->lockEditable($day->trip_id);
            ItineraryDay::query()->findOrFail($day->id)->delete();
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function addItem(ItineraryDay $day, User $user, array $data): ItineraryItem
    {
        return $this->transaction(function () use ($day, $user, $data): ItineraryItem {
            $trip = $this->lockEditable($day->trip_id);
            $day = ItineraryDay::query()->findOrFail($day->id);
            $tripPlace = isset($data['trip_place_id']) ? $this->approvedPlace($trip, $data['trip_place_id']) : null;

            return $day->items()->create([
                ...$data,
                'title' => $data['title'] ?? $tripPlace?->place->name,
                'sort_order' => $this->nextPosition($day->id),
                'created_by' => $user->id,
            ]);
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function updateItem(Trip $trip, ItineraryItem $item, array $data): ItineraryItem
    {
        return $this->transaction(function () use ($trip, $item, $data): ItineraryItem {
            $trip = $this->lockEditable($trip->id);
            $item = ItineraryItem::query()->findOrFail($item->id);

            if (isset($data['trip_place_id'])) {
                $this->approvedPlace($trip, $data['trip_place_id']);
            }

            if (isset($data['itinerary_day_id']) && (int) $data['itinerary_day_id'] !== $item->itinerary_day_id) {
                if (! $trip->itineraryDays()->whereKey($data['itinerary_day_id'])->exists()) {
                    throw ValidationException::withMessages(['itinerary_day_id' => 'This day is not part of the trip.']);
                }

                $data['sort_order'] = $this->nextPosition((int) $data['itinerary_day_id']);
            }

            $item->update($data);

            return $item;
        });
    }

    public function removeItem(Trip $trip, ItineraryItem $item): void
    {
        $this->transaction(function () use ($trip, $item): void {
            $this->lockEditable($trip->id);
            ItineraryItem::query()->findOrFail($item->id)->delete();
        });
    }

    /**
     * Saves the order of one or more days at once, so dragging an activity to another day is
     * a single all-or-nothing request. The listed days must account for exactly the activities
     * they hold now; anything else means the client was looking at an outdated itinerary.
     *
     * @param  list<array{id: int, item_ids: list<int>}>  $days
     */
    public function reorder(Trip $trip, array $days): void
    {
        $this->transaction(function () use ($trip, $days): void {
            $trip = $this->lockEditable($trip->id);
            $order = collect($days)->mapWithKeys(fn (array $day): array => [
                (int) $day['id'] => array_map(intval(...), array_values($day['item_ids'])),
            ]);

            $knownDays = $trip->itineraryDays()->whereKey($order->keys())->count();
            $current = ItineraryItem::query()->whereIn('itinerary_day_id', $order->keys())->orderBy('id')->pluck('id')->all();

            if ($knownDays !== $order->count() || $order->flatten()->sort()->values()->all() !== $current) {
                throw new BusinessRuleException('The itinerary has changed. Reload it and try again.', 409);
            }

            foreach ($order as $dayId => $itemIds) {
                foreach ($itemIds as $index => $itemId) {
                    ItineraryItem::query()->whereKey($itemId)->update([
                        'itinerary_day_id' => $dayId,
                        'sort_order' => $index + 1,
                    ]);
                }
            }
        });
    }

    private function nextPosition(int $dayId): int
    {
        return (int) ItineraryItem::query()->where('itinerary_day_id', $dayId)->max('sort_order') + 1;
    }

    private function approvedPlace(Trip $trip, int $tripPlaceId): TripPlace
    {
        $tripPlace = $trip->tripPlaces()->with('place')->find($tripPlaceId);

        if ($tripPlace === null) {
            throw ValidationException::withMessages(['trip_place_id' => 'This place is not part of the trip.']);
        }

        if ($tripPlace->status !== TripPlaceStatus::Approved) {
            throw new BusinessRuleException('Only approved places can be added to the itinerary.');
        }

        return $tripPlace;
    }

    private function ensureDateAvailable(Trip $trip, string $date): void
    {
        if (! $trip->includesDate($date)) {
            throw ValidationException::withMessages(['date' => 'The date must be within the trip dates.']);
        }

        if ($trip->itineraryDays()->whereDate('date', $date)->exists()) {
            throw new BusinessRuleException('The itinerary already has this day.', 409);
        }
    }

    private function lockEditable(int $tripId): Trip
    {
        $trip = $this->tripService->lock($tripId);

        if ($trip->isCompleted()) {
            throw new BusinessRuleException('The itinerary cannot be changed after a trip is completed.');
        }

        return $trip;
    }
}
