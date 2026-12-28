<?php

namespace Tests\Feature\Suggestions;

use App\Models\User;
use App\Modules\Trips\Models\Trip;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class RankingTest extends TestCase
{
    use RefreshDatabase;

    private User $member;

    private Trip $trip;

    protected function setUp(): void
    {
        parent::setUp();
        $this->member = User::factory()->create();
        $this->trip = Trip::factory()->withMember($this->member)->create(['destination' => 'Cebu, Philippines']);
    }

    public function test_an_empty_trip_has_an_empty_ranking(): void
    {
        $this->actingAs($this->member)->getJson($this->url('/ranking'))->assertOk()->assertJsonPath('data', []);
    }

    public function test_votes_order_places_and_ties_go_to_the_oldest(): void
    {
        $this->useOnly('votes');
        $disliked = $this->suggest('Disliked');
        $first = $this->suggest('First');
        $second = $this->suggest('Second');
        $liked = $this->suggest('Liked');
        $this->vote($liked, 1);
        $this->vote($disliked, -1);

        $this->assertSame([$liked, $first, $second, $disliked], $this->ranking()->pluck('id')->all());
        $this->assertSame([1, 2, 3, 4], $this->ranking()->pluck('ranking.rank')->all());
        // One of two members in favour is halfway between neutral and unanimous.
        $this->assertEquals([0.75, 0.5, 0.5, 0.25], $this->ranking()->pluck('ranking.score')->all());
    }

    public function test_places_in_the_destination_rank_above_places_elsewhere(): void
    {
        $this->useOnly('relevance');
        $bohol = $this->suggest('Falls', ['address' => 'Balilihan, Bohol, Philippines']);
        $unknown = $this->suggest('Unknown');
        $cebu = $this->suggest('Falls', ['address' => 'Badian, CEBU, Philippines']);

        $this->assertSame([$cebu, $unknown, $bohol], $this->ranking()->pluck('id')->all());
    }

    public function test_rejected_places_are_not_ranked(): void
    {
        $id = $this->suggest('Beach');
        $this->actingAs($this->trip->host)->patchJson($this->url("/{$id}"), ['status' => 'rejected'])->assertOk();

        $this->assertCount(0, $this->ranking());
    }

    public function test_weights_decide_which_component_wins(): void
    {
        $popular = $this->suggest('Popular', ['address' => 'Bohol']);
        $local = $this->suggest('Local', ['address' => 'Cebu']);
        $this->vote($popular, 1);

        config(['ranking.weights' => ['votes' => 1, 'proximity' => 0, 'relevance' => 0.1]]);
        $this->assertSame($popular, $this->ranking()->first()['id']);
        config(['ranking.weights' => ['votes' => 0.1, 'proximity' => 0, 'relevance' => 1]]);
        $this->assertSame($local, $this->ranking()->first()['id']);
    }

    public function test_by_default_a_unanimous_choice_beats_a_closer_place_without_votes(): void
    {
        $this->actingAs($this->trip->host)->postJson($this->url(), ['name' => 'Hotel', 'latitude' => 10.31, 'longitude' => 123.90])->assertCreated();
        $this->suggest('Next door', ['address' => 'Cebu City, Cebu', 'latitude' => 10.31, 'longitude' => 123.90]);
        $favourite = $this->suggest('Falls', ['address' => 'Balilihan, Bohol', 'latitude' => 9.77, 'longitude' => 123.94]);
        $this->vote($favourite, 1);
        $this->actingAs($this->trip->host)->putJson($this->url("/{$favourite}/vote"), ['value' => 1])->assertOk();

        $this->assertSame($favourite, $this->ranking()->first()['id']);
    }

    public function test_proximity_uses_the_nearest_approved_place(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            $this->markTestSkipped('Requires PostGIS; run with phpunit.pgsql.xml.');
        }

        $this->useOnly('proximity');
        $far = $this->suggest('Far', ['latitude' => 9.80, 'longitude' => 123.37]);
        $noPin = $this->suggest('No pin');
        $near = $this->suggest('Near', ['latitude' => 10.30, 'longitude' => 123.90]);

        // Nothing is approved yet, so there is nothing to be close to.
        $this->assertSame([null, null, null], $this->ranking()->pluck('ranking.distance_meters')->all());

        $this->actingAs($this->trip->host)->postJson($this->url(), ['name' => 'Hotel', 'latitude' => 10.31, 'longitude' => 123.90])->assertCreated();
        $ranking = $this->ranking()->where('status', 'suggested')->values();

        $this->assertSame([$near, $noPin, $far], $ranking->pluck('id')->all());
        $this->assertEqualsWithDelta(1106, $ranking[0]['ranking']['distance_meters'], 10);
        $this->assertNull($ranking[1]['ranking']['distance_meters']);
        // The only approved place has no other approved place to be measured against.
        $this->assertNull($this->ranking()->firstWhere('place.name', 'Hotel')['ranking']['distance_meters']);
    }

    private function useOnly(string $component): void
    {
        config(['ranking.weights' => [...['votes' => 0, 'proximity' => 0, 'relevance' => 0], $component => 1]]);
    }

    private function suggest(string $name, array $data = []): int
    {
        return $this->actingAs($this->member)->postJson($this->url(), ['name' => $name, ...$data])->assertCreated()->json('data.id');
    }

    private function vote(int $id, int $value): void
    {
        $this->actingAs($this->member)->putJson($this->url("/{$id}/vote"), ['value' => $value])->assertOk();
    }

    private function ranking()
    {
        return collect($this->actingAs($this->member)->getJson($this->url('/ranking'))->assertOk()->json('data'));
    }

    private function url(string $suffix = ''): string
    {
        return "/api/v1/trips/{$this->trip->id}/places{$suffix}";
    }
}
