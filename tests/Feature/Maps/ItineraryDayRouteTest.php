<?php

namespace Tests\Feature\Maps;

use App\Models\User;
use App\Modules\Trips\Enums\TripStatus;
use App\Modules\Trips\Models\Trip;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;
use Tests\TestCase;

class ItineraryDayRouteTest extends TestCase
{
    use RefreshDatabase;

    private User $member;

    private Trip $trip;

    private int $dayId;

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        Sleep::fake();

        $this->member = User::factory()->create();
        $this->trip = Trip::factory()->withMember($this->member)->create([
            'start_date' => '2027-03-01',
            'end_date' => '2027-03-05',
        ]);
        $this->actingAs($this->trip->host);
        $this->dayId = $this->postJson("/api/v1/trips/{$this->trip->id}/itinerary/days", ['date' => '2027-03-01'])
            ->assertCreated()
            ->json('data.id');
    }

    public function test_it_returns_a_cached_osrm_route_and_skips_items_without_coordinates(): void
    {
        $first = $this->addPlaceItem('Magellan Cross', 10.2935, 123.9019);
        $breakfast = $this->addCustomItem('Breakfast');
        $noPin = $this->addPlaceItem('Secret spot', null, null);
        $second = $this->addPlaceItem('Ayala Center', 10.3181, 123.9051);

        Http::fake(['router.project-osrm.org/route/v1/driving/*' => Http::response([
            'code' => 'Ok',
            'routes' => [[
                'distance' => 3878.9,
                'duration' => 538.4,
                'geometry' => ['type' => 'LineString', 'coordinates' => [[123.9018, 10.2931], [123.9053, 10.3191]]],
                'legs' => [['distance' => 3878.9, 'duration' => 538.4]],
            ]],
            'waypoints' => [
                ['location' => [123.901764, 10.293101], 'distance' => 46.6],
                ['location' => [123.905348, 10.319118], 'distance' => 115.8],
            ],
        ])]);

        $this->actingAs($this->member)->getJson($this->routeUrl())->assertOk()
            ->assertJsonPath('data.mode', 'driving')
            ->assertJsonPath('data.fallback', false)
            ->assertJsonPath('data.fallback_reason', null)
            ->assertJsonPath('data.distance_meters', 3879)
            ->assertJsonPath('data.duration_seconds', 538)
            ->assertJsonPath('data.geometry.type', 'LineString')
            ->assertJsonPath('data.stops.0.itinerary_item_id', $first)
            ->assertJsonPath('data.stops.0.snap_distance_meters', 47)
            ->assertJsonPath('data.stops.1.itinerary_item_id', $second)
            ->assertJsonPath('data.stops.1.snap_distance_meters', 116)
            ->assertJsonPath('data.legs.0.from_item_id', $first)
            ->assertJsonPath('data.legs.0.to_item_id', $second)
            ->assertJsonPath('data.legs.0.distance_meters', 3879)
            ->assertJsonCount(2, 'data.skipped_items')
            ->assertJsonPath('data.skipped_items.0.itinerary_item_id', $breakfast)
            ->assertJsonPath('data.skipped_items.1.itinerary_item_id', $noPin);

        // Second request is served from cache.
        $this->getJson($this->routeUrl())->assertOk()->assertJsonPath('data.distance_meters', 3879);
        Http::assertSentCount(1);
        Http::assertSent(fn (Request $request) => str_contains($request->url(), '123.9019,10.2935;123.9051,10.3181'));
    }

    public function test_fewer_than_two_routable_stops_does_not_call_osrm(): void
    {
        $this->addPlaceItem('Only stop', 10.2935, 123.9019);
        $this->addCustomItem('Lunch');

        Http::fake();

        $this->getJson($this->routeUrl())->assertOk()
            ->assertJsonPath('data.fallback', false)
            ->assertJsonPath('data.distance_meters', 0)
            ->assertJsonPath('data.duration_seconds', null)
            ->assertJsonPath('data.geometry', null)
            ->assertJsonCount(1, 'data.stops')
            ->assertJsonCount(0, 'data.legs')
            ->assertJsonCount(1, 'data.skipped_items');

        Http::assertNothingSent();
    }

    public function test_no_route_falls_back_to_straight_line_distances(): void
    {
        $first = $this->addPlaceItem('Cebu', 10.30, 123.90);
        $second = $this->addPlaceItem('North', 10.31, 123.90);

        Http::fake(['*' => Http::response(['code' => 'NoRoute'], 400)]);

        $response = $this->getJson($this->routeUrl())->assertOk()
            ->assertJsonPath('data.fallback', true)
            ->assertJsonPath('data.fallback_reason', 'no_route')
            ->assertJsonPath('data.duration_seconds', null)
            ->assertJsonPath('data.geometry.type', 'LineString')
            ->assertJsonPath('data.legs.0.from_item_id', $first)
            ->assertJsonPath('data.legs.0.to_item_id', $second)
            ->assertJsonPath('data.legs.0.duration_seconds', null);

        $this->assertEqualsWithDelta(1108, $response->json('data.distance_meters'), 10);
    }

    public function test_osrm_outage_falls_back_without_caching_the_failure(): void
    {
        $this->addPlaceItem('A', 10.30, 123.90);
        $this->addPlaceItem('B', 10.31, 123.90);

        $down = true;
        Http::fake(function () use (&$down) {
            return $down
                ? Http::failedConnection()
                : Http::response([
                    'code' => 'Ok',
                    'routes' => [['distance' => 1500, 'duration' => 180, 'geometry' => ['type' => 'LineString', 'coordinates' => []], 'legs' => [['distance' => 1500, 'duration' => 180]]]],
                    'waypoints' => [['location' => [123.90, 10.30], 'distance' => 5], ['location' => [123.90, 10.31], 'distance' => 5]],
                ]);
        });

        $this->getJson($this->routeUrl())->assertOk()
            ->assertJsonPath('data.fallback', true)
            ->assertJsonPath('data.fallback_reason', 'provider_unavailable');

        $down = false;
        $this->getJson($this->routeUrl())->assertOk()
            ->assertJsonPath('data.fallback', false)
            ->assertJsonPath('data.distance_meters', 1500);
    }

    public function test_permissions_scoping_and_completed_trips(): void
    {
        $this->addPlaceItem('A', 10.30, 123.90);
        $this->addPlaceItem('B', 10.31, 123.90);

        // Outsider on private trip -> 404; on public trip -> 403.
        $outsider = User::factory()->create();
        $this->actingAs($outsider)->getJson($this->routeUrl())->assertNotFound();
        $this->trip->update(['visibility' => 'public']);
        $this->actingAs($outsider)->getJson($this->routeUrl())->assertForbidden();

        // Day from another trip -> 404.
        $other = Trip::factory()->create(['host_id' => $this->trip->host_id]);
        $this->actingAs($this->trip->host)->getJson("/api/v1/trips/{$other->id}/itinerary/days/{$this->dayId}/route")->assertNotFound();

        // Completed trip stays viewable.
        $this->trip->forceFill(['status' => TripStatus::Completed])->save();
        Http::fake(['*' => Http::response(['code' => 'NoRoute'], 400)]);
        $this->actingAs($this->member)->getJson($this->routeUrl())->assertOk();
    }

    private function addPlaceItem(string $name, ?float $lat, ?float $lon): int
    {
        $placeId = $this->postJson("/api/v1/trips/{$this->trip->id}/places", array_filter([
            'name' => $name,
            'latitude' => $lat,
            'longitude' => $lon,
        ], fn ($v) => $v !== null))->assertCreated()->json('data.id');

        return $this->postJson("/api/v1/trips/{$this->trip->id}/itinerary/days/{$this->dayId}/items", [
            'trip_place_id' => $placeId,
        ])->assertCreated()->json('data.id');
    }

    private function addCustomItem(string $title): int
    {
        return $this->postJson("/api/v1/trips/{$this->trip->id}/itinerary/days/{$this->dayId}/items", [
            'title' => $title,
        ])->assertCreated()->json('data.id');
    }

    private function routeUrl(): string
    {
        return "/api/v1/trips/{$this->trip->id}/itinerary/days/{$this->dayId}/route";
    }
}
