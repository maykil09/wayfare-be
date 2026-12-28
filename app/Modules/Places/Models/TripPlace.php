<?php

namespace App\Modules\Places\Models;

use App\Models\User;
use App\Modules\Membership\Models\TripMember;
use App\Modules\Places\Enums\TripPlaceStatus;
use App\Modules\Places\Policies\TripPlacePolicy;
use App\Modules\Suggestions\Models\PlaceVote;
use App\Modules\Trips\Models\Trip;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Attributes\UsePolicy;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['place_id', 'added_by', 'status', 'notes'])]
#[UsePolicy(TripPlacePolicy::class)]
class TripPlace extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => TripPlaceStatus::class,
            'my_vote' => 'integer',
        ];
    }

    public function trip(): BelongsTo
    {
        return $this->belongsTo(Trip::class);
    }

    public function place(): BelongsTo
    {
        return $this->belongsTo(Place::class);
    }

    public function addedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'added_by');
    }

    public function votes(): HasMany
    {
        return $this->hasMany(PlaceVote::class);
    }

    /**
     * Loads everything the API shows about a trip place, including vote totals.
     */
    #[Scope]
    protected function withDetailsFor(Builder $query, User $viewer): void
    {
        // Votes from people who have since left the trip stop counting.
        $countVotes = fn (int $value) => fn (Builder $votes) => $votes
            ->where('value', $value)
            ->whereIn('place_votes.user_id', TripMember::query()
                ->select('trip_members.user_id')
                ->whereColumn('trip_members.trip_id', 'trip_places.trip_id'));

        $query->with([
            'place',
            'addedBy',
            'votes' => fn (HasMany $votes) => $votes
                ->with('user')
                ->whereExists(fn ($sub) => $sub
                    ->selectRaw('1')
                    ->from('trip_members')
                    ->join('trip_places', 'trip_places.trip_id', '=', 'trip_members.trip_id')
                    ->whereColumn('trip_places.id', 'place_votes.trip_place_id')
                    ->whereColumn('trip_members.user_id', 'place_votes.user_id'))
                ->oldest('id'),
        ])
            ->withCount([
                'votes as up_votes' => $countVotes(PlaceVote::UP),
                'votes as down_votes' => $countVotes(PlaceVote::DOWN),
            ])
            ->addSelect(['my_vote' => PlaceVote::query()
                ->select('value')
                ->whereColumn('trip_place_id', 'trip_places.id')
                ->where('user_id', $viewer->id)
                ->limit(1),
            ]);
    }

    public function voteBalance(): int
    {
        return $this->up_votes - $this->down_votes;
    }
}
