<?php

namespace Tests\Feature\Places;

use App\Models\User;
use App\Modules\Places\Models\Place;
use App\Modules\Trips\Enums\TripStatus;
use App\Modules\Trips\Models\Trip;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class TripPlaceTest extends TestCase
{
    use RefreshDatabase;

    private User $member;

    private Trip $trip;

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        $this->member = User::factory()->create();
        $this->trip = Trip::factory()->withMember($this->member)->create();
    }

    public function test_a_search_result_is_saved_as_the_user_confirmed_it(): void
    {
        $this->actingAs($this->trip->host)
            ->postJson($this->url(), $this->photonPlace(['name' => 'Our waterfall', 'latitude' => 9.81, 'notes' => 'Go early']))
            ->assertCreated()
            ->assertJsonPath('data.status', 'approved')
            ->assertJsonPath('data.notes', 'Go early')
            ->assertJsonPath('data.place.name', 'Our waterfall')
            ->assertJsonPath('data.place.latitude', 9.81)
            ->assertJsonPath('data.place.source', 'photon')
            ->assertJsonPath('data.place.external_id', 'W:123');

        $this->postJson($this->url(), $this->photonPlace())->assertConflict();
        $this->postJson($this->url(), $this->photonPlace(['external_id' => 'N:123']))->assertCreated();
    }

    public function test_trips_keep_independent_copies_of_the_same_place(): void
    {
        $other = Trip::factory()->create(['host_id' => $this->trip->host_id]);
        $this->actingAs($this->trip->host);
        $id = $this->postJson($this->url(), $this->photonPlace())->assertCreated()->json('data.id');
        $this->postJson("/api/v1/trips/{$other->id}/places", $this->photonPlace())->assertCreated();

        $this->patchJson($this->url("/{$id}"), ['name' => 'Renamed'])->assertOk()->assertJsonPath('data.place.name', 'Renamed');
        $this->getJson("/api/v1/trips/{$other->id}/places")->assertJsonPath('data.0.place.name', 'Kawasan Falls');
    }

    public function test_source_and_external_id_must_agree(): void
    {
        $this->actingAs($this->member);
        $this->postJson($this->url(), ['name' => 'X', 'external_id' => 'N:1'])->assertJsonValidationErrors('external_id');
        $this->postJson($this->url(), ['name' => 'X', 'source' => 'photon'])->assertJsonValidationErrors(['external_id', 'latitude', 'longitude']);
        $this->postJson($this->url(), $this->photonPlace(['external_id' => 'ChIJabc']))->assertJsonValidationErrors('external_id');
        $this->postJson($this->url(), $this->photonPlace(['source' => 'google']))->assertJsonValidationErrors('source');
    }

    public function test_manual_places_need_only_a_name(): void
    {
        $this->actingAs($this->member);
        $this->postJson($this->url(), ['name' => 'Lola\'s house', 'category' => 'accommodation'])
            ->assertCreated()
            ->assertJsonPath('data.status', 'suggested')
            ->assertJsonPath('data.place.source', 'manual')
            ->assertJsonPath('data.place.latitude', null);

        $this->postJson($this->url(), ['name' => 'Lola\'s house'])->assertConflict();
        $this->postJson($this->url(), ['name' => 'Lola\'s house', 'latitude' => 10, 'longitude' => 123])->assertCreated();
        $this->postJson($this->url(), ['name' => 'X', 'latitude' => 10])->assertJsonValidationErrors('longitude');
        $this->postJson($this->url(), ['name' => 'X', 'latitude' => 95, 'longitude' => 0])->assertJsonValidationErrors('latitude');
    }

    public function test_the_marker_can_be_moved_only_as_a_pair(): void
    {
        $id = $this->actingAs($this->trip->host)->postJson($this->url(), $this->photonPlace())->json('data.id');

        $this->patchJson($this->url("/{$id}"), ['latitude' => 10.5, 'longitude' => 124.1])->assertOk()
            ->assertJsonPath('data.place.latitude', 10.5)->assertJsonPath('data.place.longitude', 124.1);
        $this->patchJson($this->url("/{$id}"), ['latitude' => 11])->assertJsonValidationErrors('longitude');
        $this->patchJson($this->url("/{$id}"), ['latitude' => null])->assertJsonValidationErrors('longitude');
        $this->patchJson($this->url("/{$id}"), ['latitude' => null, 'longitude' => null])->assertOk()->assertJsonPath('data.place.latitude', null);
    }

    public function test_list_can_be_filtered(): void
    {
        $this->actingAs($this->trip->host)->postJson($this->url(), ['name' => 'Cafe', 'category' => 'cafe']);
        $this->actingAs($this->member)->postJson($this->url(), ['name' => 'Beach', 'category' => 'beach']);

        $this->getJson($this->url())->assertOk()->assertJsonCount(2, 'data');
        $this->getJson($this->url('?category=cafe'))->assertJsonCount(1, 'data')->assertJsonPath('data.0.place.name', 'Cafe');
        $this->getJson($this->url('?status=suggested'))->assertJsonCount(1, 'data')->assertJsonPath('data.0.place.name', 'Beach');
    }

    public function test_only_members_can_see_or_add_places_even_on_public_trips(): void
    {
        $this->actingAs(User::factory()->create());
        $this->getJson($this->url())->assertNotFound();
        $this->postJson($this->url(), $this->photonPlace())->assertNotFound();

        $this->trip->update(['visibility' => 'public']);
        $this->getJson($this->url())->assertForbidden();
        $this->postJson($this->url(), ['name' => 'X'])->assertForbidden();
    }

    public function test_members_manage_their_own_suggestions_until_approved(): void
    {
        $id = $this->actingAs($this->member)->postJson($this->url(), ['name' => 'Beach'])->json('data.id');

        $this->patchJson($this->url("/{$id}"), ['notes' => 'Bring towels'])->assertOk()->assertJsonPath('data.notes', 'Bring towels');
        $this->patchJson($this->url("/{$id}"), ['status' => 'approved'])->assertForbidden();

        $this->actingAs($this->trip->host)->patchJson($this->url("/{$id}"), ['status' => 'approved'])->assertOk()->assertJsonPath('data.status', 'approved');
        $this->actingAs($this->member)->deleteJson($this->url("/{$id}"))->assertForbidden();
        $this->actingAs($this->trip->host)->deleteJson($this->url("/{$id}"))->assertOk();
        $this->assertDatabaseCount('places', 0);
    }

    public function test_members_cannot_touch_places_added_by_others(): void
    {
        $id = $this->actingAs($this->trip->host)->postJson($this->url(), $this->photonPlace())->json('data.id');

        $this->actingAs($this->member);
        $this->patchJson($this->url("/{$id}"), ['notes' => 'x'])->assertForbidden();
        $this->deleteJson($this->url("/{$id}"))->assertForbidden();
    }

    public function test_former_members_lose_access_to_places_they_added(): void
    {
        $id = $this->actingAs($this->member)->postJson($this->url(), ['name' => 'Beach'])->json('data.id');
        $this->trip->members()->where('user_id', $this->member->id)->delete();

        $this->patchJson($this->url("/{$id}"), ['notes' => 'x'])->assertNotFound();
        $this->deleteJson($this->url("/{$id}"))->assertNotFound();
    }

    public function test_place_ids_from_another_trip_are_not_found(): void
    {
        $id = $this->actingAs($this->trip->host)->postJson($this->url(), ['name' => 'Beach'])->json('data.id');
        $other = Trip::factory()->create(['host_id' => $this->trip->host_id]);

        $this->deleteJson("/api/v1/trips/{$other->id}/places/{$id}")->assertNotFound();
    }

    public function test_completed_trips_are_read_only(): void
    {
        $id = $this->actingAs($this->trip->host)->postJson($this->url(), ['name' => 'Beach'])->json('data.id');
        $this->trip->forceFill(['status' => TripStatus::Completed])->save();

        $this->getJson($this->url())->assertOk()->assertJsonCount(1, 'data');
        $this->postJson($this->url(), $this->photonPlace())->assertUnprocessable();
        $this->postJson($this->url(), ['name' => 'Late'])->assertUnprocessable();
        $this->patchJson($this->url("/{$id}"), ['notes' => 'x'])->assertUnprocessable();
        $this->deleteJson($this->url("/{$id}"))->assertUnprocessable();
    }

    public function test_postgis_location_follows_the_coordinates(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            $this->markTestSkipped('Requires PostGIS; run with phpunit.pgsql.xml.');
        }

        $this->actingAs($this->trip->host)->postJson($this->url(), $this->photonPlace())->assertCreated();
        $this->postJson($this->url(), ['name' => 'Nowhere'])->assertCreated();

        // About 1.1 km north of the stored point; swapped coordinates would be far away.
        $within = fn (int $meters) => Place::query()
            ->whereRaw('ST_DWithin(location, ST_SetSRID(ST_MakePoint(123.37, 9.81), 4326)::geography, ?)', [$meters])->count();
        $this->assertSame(1, $within(1200));
        $this->assertSame(0, $within(1000));
    }

    private function photonPlace(array $overrides = []): array
    {
        return [
            'source' => 'photon', 'external_id' => 'W:123', 'name' => 'Kawasan Falls', 'address' => 'Badian, Cebu',
            'category' => 'attraction', 'latitude' => 9.8, 'longitude' => 123.37, ...$overrides,
        ];
    }

    private function url(string $suffix = ''): string
    {
        return "/api/v1/trips/{$this->trip->id}/places{$suffix}";
    }
}
