<?php

namespace Tests\Feature\Trips;

use App\Models\User;
use App\Modules\Trips\Enums\TripStatus;
use App\Modules\Trips\Models\Trip;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class TripEndpointsTest extends TestCase
{
    use RefreshDatabase;

    public function test_creating_a_trip_makes_the_creator_its_host(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->postJson('/api/v1/trips', [
            'name' => 'Island hopping',
            'destination' => 'Palawan',
            'start_date' => '2027-03-01',
            'end_date' => '2027-03-05',
            'status' => 'completed',
            'host_id' => 999,
        ])->assertCreated()
            ->assertJsonPath('data.status', 'planning')
            ->assertJsonPath('data.visibility', 'private')
            ->assertJsonPath('data.host.id', $user->id)
            ->assertJsonPath('data.my_role', 'host')
            ->assertJsonPath('data.members_count', 1);
    }

    public function test_guests_and_suspended_users_are_rejected(): void
    {
        $this->getJson('/api/v1/trips')->assertUnauthorized();
        $this->actingAs(User::factory()->suspended()->create())->getJson('/api/v1/trips')->assertForbidden();
    }

    public function test_end_date_cannot_precede_start_date(): void
    {
        $trip = Trip::factory()->create(['start_date' => '2027-03-01', 'end_date' => '2027-03-05']);

        $this->actingAs($trip->host)->postJson('/api/v1/trips', [
            'name' => 'Trip', 'destination' => 'Cebu', 'start_date' => '2027-03-05', 'end_date' => '2027-03-01',
        ])->assertJsonValidationErrors('end_date');

        $this->patchJson("/api/v1/trips/{$trip->id}", ['end_date' => '2027-02-01'])->assertJsonValidationErrors('end_date');
        $this->patchJson("/api/v1/trips/{$trip->id}", ['start_date' => null])->assertJsonValidationErrors('start_date');
    }

    public function test_listing_only_shows_own_trips_and_supports_filters(): void
    {
        $user = User::factory()->create();
        Trip::factory()->create(['host_id' => $user->id, 'name' => 'Beach week']);
        Trip::factory()->status(TripStatus::Upcoming)->withMember($user)->create(['name' => 'Mountain climb']);
        Trip::factory()->create();

        $this->actingAs($user);
        $this->getJson('/api/v1/trips')->assertOk()->assertJsonCount(2, 'data')->assertJsonPath('meta.total', 2);
        $this->getJson('/api/v1/trips?status=upcoming')
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.my_role', 'member')
            ->assertJsonPath('data.0.members_count', 2);
        $this->getJson('/api/v1/trips?search=BEACH')->assertJsonCount(1, 'data')->assertJsonPath('data.0.name', 'Beach week');
        $this->getJson('/api/v1/trips?status=nope')->assertJsonValidationErrors('status');
    }

    public function test_private_trips_are_hidden_from_outsiders_including_platform_admins(): void
    {
        $trip = Trip::factory()->create();

        foreach ([User::factory()->create(), User::factory()->admin()->create()] as $outsider) {
            $this->actingAs($outsider);
            $this->getJson("/api/v1/trips/{$trip->id}")->assertNotFound()->assertJsonPath('code', 'NOT_FOUND');
            $this->patchJson("/api/v1/trips/{$trip->id}", [])->assertNotFound();
            $this->patchJson("/api/v1/trips/{$trip->id}/status", [])->assertNotFound();
            $this->deleteJson("/api/v1/trips/{$trip->id}")->assertNotFound();
        }
    }

    public function test_public_trips_can_be_viewed_but_not_managed_by_outsiders(): void
    {
        $trip = Trip::factory()->create(['visibility' => 'public']);

        $this->actingAs(User::factory()->create());
        $this->getJson("/api/v1/trips/{$trip->id}")->assertOk()->assertJsonPath('data.my_role', null);
        $this->getJson("/api/v1/trips/{$trip->id}/members")->assertForbidden();
        $this->deleteJson("/api/v1/trips/{$trip->id}")->assertForbidden();
    }

    public function test_members_do_not_get_host_permissions(): void
    {
        $member = User::factory()->create();
        $trip = Trip::factory()->withMember($member)->create();

        $this->actingAs($member);
        $this->getJson("/api/v1/trips/{$trip->id}")->assertOk();
        $this->patchJson("/api/v1/trips/{$trip->id}", ['name' => 'Mine'])->assertForbidden();
        $this->patchJson("/api/v1/trips/{$trip->id}/status", ['status' => 'upcoming'])->assertForbidden();
        $this->deleteJson("/api/v1/trips/{$trip->id}")->assertForbidden();
    }

    public function test_the_host_can_move_a_trip_through_its_whole_lifecycle(): void
    {
        $trip = Trip::factory()->create();
        $this->actingAs($trip->host);

        foreach (['upcoming', 'ongoing', 'completed'] as $status) {
            $this->patchJson("/api/v1/trips/{$trip->id}/status", ['status' => $status])
                ->assertOk()->assertJsonPath('data.status', $status);
        }
    }

    #[DataProvider('invalidTransitions')]
    public function test_skipping_or_reversing_the_lifecycle_is_rejected(TripStatus $from, TripStatus $to): void
    {
        $trip = Trip::factory()->status($from)->create();

        $this->actingAs($trip->host)
            ->patchJson("/api/v1/trips/{$trip->id}/status", ['status' => $to->value])
            ->assertUnprocessable()->assertJsonPath('code', 'BUSINESS_RULE_VIOLATION');

        $this->assertSame($from, $trip->fresh()->status);
    }

    public static function invalidTransitions(): array
    {
        return [
            'skip' => [TripStatus::Planning, TripStatus::Ongoing],
            'same' => [TripStatus::Planning, TripStatus::Planning],
            'back' => [TripStatus::Ongoing, TripStatus::Upcoming],
            'reopen' => [TripStatus::Completed, TripStatus::Ongoing],
        ];
    }

    public function test_completed_trips_are_read_only_except_visibility(): void
    {
        $trip = Trip::factory()->status(TripStatus::Completed)->create();
        $this->actingAs($trip->host);

        $this->patchJson("/api/v1/trips/{$trip->id}", ['name' => 'New'])->assertUnprocessable();
        $this->patchJson("/api/v1/trips/{$trip->id}", ['visibility' => 'public'])->assertOk();
    }

    public function test_deleting_archives_the_trip(): void
    {
        $trip = Trip::factory()->create();

        $this->actingAs($trip->host)->deleteJson("/api/v1/trips/{$trip->id}")->assertOk();
        $this->getJson("/api/v1/trips/{$trip->id}")->assertNotFound();
        $this->getJson('/api/v1/trips')->assertJsonCount(0, 'data');
        $this->assertSoftDeleted($trip);
    }

    public function test_malformed_ids_are_not_found(): void
    {
        $this->actingAs(User::factory()->create());
        $this->getJson('/api/v1/trips/abc')->assertNotFound();
        $this->getJson('/api/v1/trips/99999999999999999999999')->assertNotFound();
    }
}
