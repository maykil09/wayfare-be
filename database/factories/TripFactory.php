<?php

namespace Database\Factories;

use App\Models\User;
use App\Modules\Membership\Enums\TripRole;
use App\Modules\Trips\Enums\TripStatus;
use App\Modules\Trips\Enums\TripVisibility;
use App\Modules\Trips\Models\Trip;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Trip>
 */
class TripFactory extends Factory
{
    protected $model = Trip::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'host_id' => User::factory(),
            'name' => fake()->words(3, true),
            'description' => fake()->sentence(),
            'destination' => fake()->city(),
            'start_date' => now()->addMonth()->toDateString(),
            'end_date' => now()->addMonth()->addDays(5)->toDateString(),
            'status' => TripStatus::Planning,
            'visibility' => TripVisibility::Private,
        ];
    }

    public function configure(): static
    {
        return $this->afterCreating(fn (Trip $trip) => $trip->members()->create([
            'user_id' => $trip->host_id,
            'role' => TripRole::Host,
            'joined_at' => now(),
        ]));
    }

    public function status(TripStatus $status): static
    {
        return $this->state(['status' => $status]);
    }

    public function withMember(User $user): static
    {
        return $this->afterCreating(fn (Trip $trip) => $trip->members()->create([
            'user_id' => $user->id,
            'role' => TripRole::Member,
            'joined_at' => now(),
        ]));
    }
}
