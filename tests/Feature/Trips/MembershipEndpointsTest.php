<?php

namespace Tests\Feature\Trips;

use App\Models\User;
use App\Modules\Membership\Enums\TripRole;
use App\Modules\Trips\Models\Trip;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MembershipEndpointsTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private Trip $trip;

    protected function setUp(): void
    {
        parent::setUp();
        $this->user = User::factory()->create();
        $this->trip = Trip::factory()->withMember($this->user)->create();
    }

    public function test_members_can_list_members_without_seeing_emails(): void
    {
        $this->actingAs($this->user)->getJson("/api/v1/trips/{$this->trip->id}/members")
            ->assertOk()->assertJsonCount(2, 'data')->assertJsonMissingPath('data.0.user.email');

        $this->actingAs(User::factory()->create())->getJson("/api/v1/trips/{$this->trip->id}/members")->assertNotFound();
    }

    public function test_host_can_remove_a_member_who_then_loses_access(): void
    {
        $this->actingAs($this->trip->host)->deleteJson($this->memberUrl($this->user))->assertOk();
        $this->actingAs($this->user)->getJson("/api/v1/trips/{$this->trip->id}")->assertNotFound();
    }

    public function test_members_can_leave_but_not_remove_others(): void
    {
        $other = User::factory()->create();
        $this->trip->members()->create(['user_id' => $other->id, 'role' => TripRole::Member, 'joined_at' => now()]);

        $this->actingAs($this->user);
        $this->deleteJson($this->memberUrl($other))->assertForbidden();
        $this->deleteJson($this->memberUrl($this->user))->assertOk();
    }

    public function test_the_host_cannot_leave(): void
    {
        $this->actingAs($this->trip->host)->deleteJson($this->memberUrl($this->trip->host))->assertUnprocessable();
    }

    public function test_hosting_can_be_transferred_leaving_exactly_one_host(): void
    {
        $oldHost = $this->trip->host;

        $this->actingAs($this->user)->patchJson($this->memberUrl($this->user), ['role' => 'host'])->assertForbidden();
        $this->actingAs($oldHost)->patchJson($this->memberUrl($this->user), ['role' => 'host'])->assertOk();

        $trip = $this->trip->fresh();
        $this->assertSame($this->user->id, $trip->host_id);
        $this->assertSame(TripRole::Host, $trip->roleOf($this->user));
        $this->assertSame(TripRole::Member, $trip->roleOf($oldHost));
    }

    public function test_member_ids_from_another_trip_are_not_found(): void
    {
        $other = Trip::factory()->create();
        $member = $other->members()->first();

        $this->actingAs($this->trip->host)->deleteJson("/api/v1/trips/{$this->trip->id}/members/{$member->id}")->assertNotFound();
    }

    private function memberUrl(User $user): string
    {
        return "/api/v1/trips/{$this->trip->id}/members/".$this->trip->members()->where('user_id', $user->id)->value('id');
    }
}
