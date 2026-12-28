<?php

namespace App\Modules\Suggestions\Services;

use App\Models\User;
use App\Modules\Places\Enums\TripPlaceStatus;
use App\Modules\Places\Models\TripPlace;
use App\Modules\Trips\Models\Trip;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class RankingService
{
    /**
     * Used when a component cannot be judged, such as distance for a place without a pin,
     * so missing data neither helps nor hurts.
     */
    private const NEUTRAL = 0.5;

    /**
     * Every place still in the running, best first.
     *
     * @return Collection<int, array{trip_place: TripPlace, rank: int, score: float, components: array<string, float>, distance_meters: ?int}>
     */
    public function rank(Trip $trip, User $viewer): Collection
    {
        $tripPlaces = $trip->tripPlaces()
            ->withDetailsFor($viewer)
            ->where('status', '!=', TripPlaceStatus::Rejected)
            ->get();
        $memberCount = max(1, $trip->members()->count());
        $distances = $this->distancesToPlannedPlaces($trip);

        return $tripPlaces
            ->map(function (TripPlace $tripPlace) use ($trip, $memberCount, $distances): array {
                $distance = $distances[$tripPlace->id] ?? null;
                $components = [
                    'votes' => $this->voteScore($tripPlace, $memberCount),
                    'proximity' => $this->proximityScore($distance),
                    'relevance' => $this->relevanceScore($tripPlace, $trip),
                ];

                return [
                    'trip_place' => $tripPlace,
                    'score' => $this->weightedAverage($components),
                    'components' => $components,
                    'distance_meters' => $distance === null ? null : (int) round($distance),
                ];
            })
            // Ties go to the place with more net votes, then to the one added first.
            ->sort(fn (array $a, array $b): int => [$b['score'], $b['trip_place']->voteBalance(), $a['trip_place']->id]
                <=> [$a['score'], $a['trip_place']->voteBalance(), $b['trip_place']->id])
            ->values()
            ->map(fn (array $entry, int $index): array => [...$entry, 'rank' => $index + 1]);
    }

    /**
     * Net votes as a share of the group: everyone against is 0, no votes is 0.5, everyone for is 1.
     */
    private function voteScore(TripPlace $tripPlace, int $memberCount): float
    {
        return ($tripPlace->voteBalance() / $memberCount + 1) / 2;
    }

    private function proximityScore(?float $distance): float
    {
        $halfDistance = config('ranking.proximity_half_distance_meters');

        return $distance === null ? self::NEUTRAL : $halfDistance / ($halfDistance + $distance);
    }

    /**
     * Whether the place's address mentions the destination ("Cebu" for "Cebu, Philippines").
     */
    private function relevanceScore(TripPlace $tripPlace, Trip $trip): float
    {
        $address = $tripPlace->place->address;
        $destination = trim(Str::before($trip->destination, ','));

        if (blank($address) || $destination === '') {
            return self::NEUTRAL;
        }

        return Str::contains(Str::ascii($address), Str::ascii($destination), ignoreCase: true) ? 1.0 : 0.0;
    }

    /**
     * @param  array<string, float>  $components
     */
    private function weightedAverage(array $components): float
    {
        $weights = array_intersect_key(config('ranking.weights'), $components);
        $total = array_sum($weights);

        if ($total <= 0) {
            return 0.0;
        }

        $sum = 0.0;
        foreach ($weights as $name => $weight) {
            $sum += $weight * $components[$name];
        }

        return round($sum / $total, 4);
    }

    /**
     * Metres from each place to the nearest other approved place, keyed by trip place id.
     *
     * @return array<int, float>
     */
    private function distancesToPlannedPlaces(Trip $trip): array
    {
        // The SQLite test database has no PostGIS, so there proximity stays neutral.
        if (DB::getDriverName() !== 'pgsql') {
            return [];
        }

        return DB::table('trip_places as candidate')
            ->join('places as candidate_place', 'candidate_place.id', '=', 'candidate.place_id')
            ->join('trip_places as planned', fn ($join) => $join
                ->on('planned.trip_id', '=', 'candidate.trip_id')
                ->on('planned.id', '!=', 'candidate.id'))
            ->join('places as planned_place', 'planned_place.id', '=', 'planned.place_id')
            ->where('candidate.trip_id', $trip->id)
            ->where('planned.status', TripPlaceStatus::Approved->value)
            ->whereNotNull('candidate_place.location')
            ->whereNotNull('planned_place.location')
            ->groupBy('candidate.id')
            ->selectRaw('candidate.id, MIN(ST_Distance(candidate_place.location, planned_place.location)) as distance')
            ->pluck('distance', 'id')
            ->map(fn (mixed $distance): float => (float) $distance)
            ->all();
    }
}
