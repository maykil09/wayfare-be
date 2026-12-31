<?php

namespace App\Modules\Trips\Models;

use App\Models\User;
use App\Modules\Albums\Models\Album;
use App\Modules\Invitations\Models\TripInvitation;
use App\Modules\Itinerary\Models\ItineraryDay;
use App\Modules\Itinerary\Models\ItineraryItem;
use App\Modules\Media\Models\MediaItem;
use App\Modules\Membership\Enums\TripRole;
use App\Modules\Membership\Models\TripMember;
use App\Modules\Places\Models\TripPlace;
use App\Modules\Trips\Enums\TripStatus;
use App\Modules\Trips\Enums\TripVisibility;
use App\Modules\Trips\Policies\TripPolicy;
use Database\Factories\TripFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Attributes\UsePolicy;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;
use Illuminate\Database\Eloquent\SoftDeletes;

// host_id and status are deliberately not fillable: only the services change them.
#[Fillable(['name', 'description', 'destination', 'start_date', 'end_date', 'timezone', 'visibility'])]
#[UseFactory(TripFactory::class)]
#[UsePolicy(TripPolicy::class)]
class Trip extends Model
{
    /** @use HasFactory<TripFactory> */
    use HasFactory, SoftDeletes;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'start_date' => 'date:Y-m-d',
            'end_date' => 'date:Y-m-d',
            'status' => TripStatus::class,
            'visibility' => TripVisibility::class,
        ];
    }

    public function host(): BelongsTo
    {
        return $this->belongsTo(User::class, 'host_id');
    }

    public function members(): HasMany
    {
        return $this->hasMany(TripMember::class);
    }

    public function invitations(): HasMany
    {
        return $this->hasMany(TripInvitation::class);
    }

    public function tripPlaces(): HasMany
    {
        return $this->hasMany(TripPlace::class);
    }

    public function itineraryDays(): HasMany
    {
        return $this->hasMany(ItineraryDay::class);
    }

    public function itineraryItems(): HasManyThrough
    {
        return $this->hasManyThrough(ItineraryItem::class, ItineraryDay::class);
    }

    public function albums(): HasMany
    {
        return $this->hasMany(Album::class);
    }

    public function mediaItems(): HasManyThrough
    {
        return $this->hasManyThrough(MediaItem::class, Album::class);
    }

    /**
     * Trip dates are optional, so a missing one leaves that side open.
     */
    public function includesDate(string $date): bool
    {
        return ($this->start_date === null || $date >= $this->start_date->toDateString())
            && ($this->end_date === null || $date <= $this->end_date->toDateString());
    }

    public function roleOf(User $user): ?TripRole
    {
        return $this->members()->where('user_id', $user->id)->first()?->role;
    }

    public function isCompleted(): bool
    {
        return $this->status === TripStatus::Completed;
    }
}
