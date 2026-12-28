<?php

namespace Tests\Feature\Suggestions;

use App\Models\User;
use App\Modules\Places\Models\TripPlace;
use App\Modules\Trips\Enums\TripStatus;
use App\Modules\Trips\Models\Trip;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class VotingTest extends TestCase
{
    use RefreshDatabase;

    private User $member;

    private Trip $trip;

    private int $placeId;

    protected function setUp(): void
    {
        parent::setUp();
        $this->member = User::factory()->create();
        $this->trip = Trip::factory()->withMember($this->member)->create();
        $this->placeId = $this->actingAs($this->member)->postJson($this->url(), ['name' => 'Beach'])->assertCreated()
            ->assertJsonPath('data.votes', ['up' => 0, 'down' => 0, 'total' => 0, 'mine' => null, 'voters' => []])
            ->json('data.id');
    }

    public function test_members_can_vote_change_and_remove_their_vote(): void
    {
        $vote = $this->url("/{$this->placeId}/vote");

        $this->putJson($vote, ['value' => 1])->assertOk()
            ->assertJsonPath('data.votes.up', 1)
            ->assertJsonPath('data.votes.down', 0)
            ->assertJsonPath('data.votes.total', 1)
            ->assertJsonPath('data.votes.mine', 1)
            ->assertJsonCount(1, 'data.votes.voters')
            ->assertJsonPath('data.votes.voters.0.user.id', $this->member->id)
            ->assertJsonPath('data.votes.voters.0.value', 1);
        $this->putJson($vote, ['value' => 1])->assertOk()->assertJsonPath('data.votes.up', 1);
        $this->putJson($vote, ['value' => -1])->assertOk()
            ->assertJsonPath('data.votes.up', 0)
            ->assertJsonPath('data.votes.down', 1)
            ->assertJsonPath('data.votes.total', -1)
            ->assertJsonPath('data.votes.mine', -1)
            ->assertJsonPath('data.votes.voters.0.value', -1);
        $this->assertDatabaseCount('place_votes', 1);

        $this->deleteJson($vote)->assertOk()
            ->assertJsonPath('data.votes.mine', null)
            ->assertJsonPath('data.votes.voters', []);
        $this->deleteJson($vote)->assertOk();
        $this->assertDatabaseCount('place_votes', 0);
    }

    public function test_totals_combine_members_and_mine_is_personal(): void
    {
        $this->putJson($this->url("/{$this->placeId}/vote"), ['value' => 1]);
        $this->actingAs($this->trip->host)->putJson($this->url("/{$this->placeId}/vote"), ['value' => -1]);

        $this->getJson($this->url())
            ->assertJsonPath('data.0.votes.up', 1)
            ->assertJsonPath('data.0.votes.down', 1)
            ->assertJsonPath('data.0.votes.total', 0)
            ->assertJsonPath('data.0.votes.mine', -1)
            ->assertJsonCount(2, 'data.0.votes.voters')
            ->assertJsonPath('data.0.votes.voters.0.user.id', $this->member->id)
            ->assertJsonPath('data.0.votes.voters.0.value', 1)
            ->assertJsonPath('data.0.votes.voters.1.user.id', $this->trip->host->id)
            ->assertJsonPath('data.0.votes.voters.1.value', -1);
    }

    public function test_only_valid_values_are_accepted(): void
    {
        foreach ([0, 2, 100, 'up', null] as $value) {
            $this->putJson($this->url("/{$this->placeId}/vote"), ['value' => $value])->assertJsonValidationErrors('value');
        }
    }

    public function test_outsiders_cannot_vote_or_see_the_ranking(): void
    {
        $this->actingAs(User::factory()->create());
        $this->putJson($this->url("/{$this->placeId}/vote"), ['value' => 1])->assertNotFound();
        $this->getJson($this->url('/ranking'))->assertNotFound();

        $this->trip->update(['visibility' => 'public']);
        $this->putJson($this->url("/{$this->placeId}/vote"), ['value' => 1])->assertForbidden();
        $this->deleteJson($this->url("/{$this->placeId}/vote"))->assertForbidden();
        $this->getJson($this->url('/ranking'))->assertForbidden();
    }

    public function test_a_place_cannot_be_voted_on_through_another_trip(): void
    {
        $other = Trip::factory()->withMember($this->member)->create();

        $this->putJson("/api/v1/trips/{$other->id}/places/{$this->placeId}/vote", ['value' => 1])->assertNotFound();
    }

    public function test_votes_stop_counting_when_a_member_leaves(): void
    {
        $this->putJson($this->url("/{$this->placeId}/vote"), ['value' => 1]);
        $this->trip->members()->where('user_id', $this->member->id)->delete();

        $this->actingAs($this->trip->host)->getJson($this->url())
            ->assertJsonPath('data.0.votes.up', 0)
            ->assertJsonPath('data.0.votes.voters', []);
    }

    public function test_voting_closes_when_rejected_or_completed_but_results_stay_visible(): void
    {
        $vote = $this->url("/{$this->placeId}/vote");
        $this->putJson($vote, ['value' => 1])->assertOk();

        $this->setPlaceStatus('rejected');
        $this->actingAs($this->member)->putJson($vote, ['value' => -1])->assertUnprocessable();
        $this->setPlaceStatus('approved');
        $this->actingAs($this->member)->putJson($vote, ['value' => 1])->assertOk();

        $this->trip->forceFill(['status' => TripStatus::Completed])->save();
        $this->putJson($vote, ['value' => -1])->assertUnprocessable();
        $this->deleteJson($vote)->assertUnprocessable();
        $this->getJson($this->url('/ranking'))->assertOk()->assertJsonPath('data.0.votes.up', 1);
    }

    public function test_only_the_host_decides_and_the_decision_locks_the_suggestion(): void
    {
        $place = $this->url("/{$this->placeId}");
        $this->patchJson($place, ['status' => 'rejected'])->assertForbidden();

        foreach (['approved', 'rejected'] as $status) {
            $this->setPlaceStatus($status);
            $this->actingAs($this->member);
            $this->patchJson($place, ['name' => 'Something else'])->assertForbidden();
            $this->deleteJson($place)->assertForbidden();
        }

        $this->postJson($this->url(), ['name' => 'Beach'])->assertConflict()->assertJsonPath('message', 'This place was already suggested and rejected.');
        $this->getJson($this->url('?status=rejected'))->assertJsonCount(1, 'data');
        $this->setPlaceStatus('suggested');
        $this->actingAs($this->member)->patchJson($place, ['name' => 'Better beach'])->assertOk();
    }

    public function test_removing_a_place_removes_its_votes(): void
    {
        $this->putJson($this->url("/{$this->placeId}/vote"), ['value' => 1]);
        $this->deleteJson($this->url("/{$this->placeId}"))->assertOk();

        $this->assertDatabaseCount('place_votes', 0);
        $this->assertSame(0, TripPlace::count());
    }

    private function setPlaceStatus(string $status): void
    {
        $this->actingAs($this->trip->host)->patchJson($this->url("/{$this->placeId}"), ['status' => $status])
            ->assertOk()->assertJsonPath('data.status', $status);
    }

    private function url(string $suffix = ''): string
    {
        return "/api/v1/trips/{$this->trip->id}/places{$suffix}";
    }
}
