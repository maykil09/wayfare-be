<?php

namespace Tests\Feature\Itinerary;

use App\Models\User;
use App\Modules\Itinerary\Models\ItineraryItem;
use App\Modules\Trips\Enums\TripStatus;
use App\Modules\Trips\Models\Trip;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ItineraryTest extends TestCase
{
    use RefreshDatabase;

    private User $member;

    private Trip $trip;

    protected function setUp(): void
    {
        parent::setUp();
        $this->member = User::factory()->create();
        $this->trip = Trip::factory()->withMember($this->member)->create(['start_date' => '2027-03-01', 'end_date' => '2027-03-05']);
        $this->actingAs($this->trip->host);
    }

    public function test_the_host_builds_a_schedule_that_members_can_read(): void
    {
        $second = $this->day('2027-03-02', ['title' => 'Falls day']);
        $first = $this->day('2027-03-01');
        $place = $this->place('Kawasan Falls');
        $this->item($second, ['title' => 'Breakfast', 'start_time' => '08:00', 'end_time' => '09:00']);
        $this->item($second, ['trip_place_id' => $place, 'start_time' => '10:00']);

        $this->actingAs($this->member)->getJson($this->url())->assertOk()
            ->assertJsonPath('data.0.id', $first)
            ->assertJsonPath('data.0.items', [])
            ->assertJsonPath('data.1.title', 'Falls day')
            ->assertJsonPath('data.1.outside_trip_dates', false)
            ->assertJsonPath('data.1.items.0.start_time', '08:00')
            ->assertJsonPath('data.1.items.0.place', null)
            ->assertJsonPath('data.1.items.1.title', 'Kawasan Falls')
            ->assertJsonPath('data.1.items.1.place.trip_place_id', $place)
            ->assertJsonPath('data.1.items.1.sort_order', 2);

        $this->getJson($this->url('?date=2027-03-02'))->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $second);
        $this->getJson($this->url('?date=2027-03-04'))->assertJsonPath('data', []);
    }

    public function test_only_the_host_can_change_the_itinerary(): void
    {
        $day = $this->day('2027-03-01');
        $item = $this->item($day, ['title' => 'Lunch']);

        foreach ([[$this->member, 403], [User::factory()->create(), 404]] as [$user, $status]) {
            $this->actingAs($user);
            $this->postJson($this->url('/days'), ['date' => '2027-03-02'])->assertStatus($status);
            $this->patchJson($this->url("/days/{$day}"), ['title' => 'x'])->assertStatus($status);
            $this->deleteJson($this->url("/days/{$day}"))->assertStatus($status);
            $this->postJson($this->url("/days/{$day}/items"), ['title' => 'x'])->assertStatus($status);
            $this->patchJson($this->url("/items/{$item}"), ['title' => 'x'])->assertStatus($status);
            $this->deleteJson($this->url("/items/{$item}"))->assertStatus($status);
            $this->putJson($this->url('/order'), ['days' => [['id' => $day, 'item_ids' => [$item]]]])->assertStatus($status);
        }
        $this->getJson($this->url())->assertNotFound();
    }

    public function test_days_are_unique_and_within_the_trip_dates(): void
    {
        $day = $this->day('2027-03-01');
        $this->day('2027-03-05');

        $this->postJson($this->url('/days'), ['date' => '2027-03-01'])->assertConflict();
        $this->postJson($this->url('/days'), ['date' => '2027-02-28'])->assertJsonValidationErrors('date');
        $this->postJson($this->url('/days'), ['date' => '2027-03-06'])->assertJsonValidationErrors('date');
        $this->patchJson($this->url("/days/{$day}"), ['date' => '2027-03-05'])->assertConflict();
        $this->patchJson($this->url("/days/{$day}"), ['date' => '2027-03-02'])->assertOk()->assertJsonPath('data.date', '2027-03-02');
    }

    public function test_changing_trip_dates_keeps_days_but_flags_them(): void
    {
        $day = $this->day('2027-03-01');
        $this->patchJson("/api/v1/trips/{$this->trip->id}", ['start_date' => '2027-03-03'])->assertOk();

        $this->getJson($this->url())->assertJsonPath('data.0.outside_trip_dates', true);
        $this->patchJson($this->url("/days/{$day}"), ['date' => '2027-03-01', 'title' => 'Still editable'])->assertOk();
        $this->patchJson($this->url("/days/{$day}"), ['date' => '2027-03-03'])->assertOk()->assertJsonPath('data.outside_trip_dates', false);
    }

    public function test_only_approved_places_of_this_trip_can_be_scheduled(): void
    {
        $day = $this->day('2027-03-01');
        $suggested = $this->actingAs($this->member)->postJson($this->placesUrl(), ['name' => 'Beach'])->json('data.id');
        $other = Trip::factory()->create(['host_id' => $this->trip->host_id]);
        $this->actingAs($this->trip->host);
        $foreign = $this->postJson("/api/v1/trips/{$other->id}/places", ['name' => 'Elsewhere'])->json('data.id');

        $this->postJson($this->url("/days/{$day}/items"), ['trip_place_id' => $suggested])->assertUnprocessable()->assertJsonPath('code', 'BUSINESS_RULE_VIOLATION');
        $this->postJson($this->url("/days/{$day}/items"), ['trip_place_id' => $foreign])->assertJsonValidationErrors('trip_place_id');

        $this->patchJson($this->placesUrl("/{$suggested}"), ['status' => 'approved'])->assertOk();
        $this->postJson($this->url("/days/{$day}/items"), ['trip_place_id' => $suggested])->assertCreated();
    }

    public function test_scheduled_places_cannot_be_removed_or_unapproved(): void
    {
        $place = $this->place('Falls');
        $item = $this->item($this->day('2027-03-01'), ['trip_place_id' => $place]);

        $this->deleteJson($this->placesUrl("/{$place}"))->assertConflict();
        $this->patchJson($this->placesUrl("/{$place}"), ['status' => 'rejected'])->assertConflict();
        $this->patchJson($this->placesUrl("/{$place}"), ['status' => 'approved', 'notes' => 'ok'])->assertOk();

        $this->deleteJson($this->url("/items/{$item}"))->assertOk();
        $this->deleteJson($this->placesUrl("/{$place}"))->assertOk();
    }

    public function test_times_are_validated_even_when_sent_separately(): void
    {
        $day = $this->day('2027-03-01');
        $items = $this->url("/days/{$day}/items");

        $this->postJson($items, [])->assertJsonValidationErrors('title');
        $this->postJson($items, ['title' => 'x', 'end_time' => '10:00'])->assertJsonValidationErrors('start_time');
        $this->postJson($items, ['title' => 'x', 'start_time' => '10:00', 'end_time' => '10:00'])->assertJsonValidationErrors('end_time');
        $this->postJson($items, ['title' => 'x', 'start_time' => '25:00'])->assertJsonValidationErrors('start_time');

        $item = $this->url('/items/'.$this->item($day, ['title' => 'x', 'start_time' => '10:00', 'end_time' => '11:00']));
        $this->patchJson($item, ['start_time' => '12:00'])->assertJsonValidationErrors('end_time');
        $this->patchJson($item, ['start_time' => null])->assertJsonValidationErrors('start_time');
        $this->patchJson($item, ['end_time' => '12:30'])->assertOk()->assertJsonPath('data.end_time', '12:30');
        $this->patchJson($item, ['start_time' => null, 'end_time' => null])->assertOk()->assertJsonPath('data.start_time', null);
    }

    public function test_reordering_within_and_across_days(): void
    {
        [$one, $two] = [$this->day('2027-03-01'), $this->day('2027-03-02')];
        [$a, $b, $c] = [$this->item($one, ['title' => 'A']), $this->item($one, ['title' => 'B']), $this->item($two, ['title' => 'C'])];

        $this->putJson($this->url('/order'), ['days' => [['id' => $one, 'item_ids' => [$b, $a]]]])->assertOk()
            ->assertJsonPath('data.0.items.0.id', $b)->assertJsonPath('data.0.items.1.id', $a);

        $this->putJson($this->url('/order'), ['days' => [['id' => $one, 'item_ids' => []], ['id' => $two, 'item_ids' => [$a, $c, $b]]]])->assertOk()
            ->assertJsonPath('data.0.items', [])
            ->assertJsonPath('data.1.items.0.id', $a)->assertJsonPath('data.1.items.2.id', $b);
    }

    public function test_incomplete_or_foreign_orders_change_nothing(): void
    {
        [$one, $two] = [$this->day('2027-03-01'), $this->day('2027-03-02')];
        [$a, $b, $c] = [$this->item($one, ['title' => 'A']), $this->item($one, ['title' => 'B']), $this->item($two, ['title' => 'C'])];
        $other = Trip::factory()->create(['host_id' => $this->trip->host_id]);
        $foreignDay = $this->postJson("/api/v1/trips/{$other->id}/itinerary/days", ['date' => $other->start_date->toDateString()])->json('data.id');
        $before = ItineraryItem::orderBy('id')->get(['id', 'itinerary_day_id', 'sort_order'])->toArray();

        foreach ([
            [['id' => $one, 'item_ids' => [$a]]],
            [['id' => $one, 'item_ids' => [$a, $a]]],
            [['id' => $one, 'item_ids' => [$b, $a, $c]]],
            [['id' => $one, 'item_ids' => [$b, $a]], ['id' => $foreignDay, 'item_ids' => []]],
        ] as $days) {
            $this->putJson($this->url('/order'), ['days' => $days])->assertConflict();
        }

        $this->assertSame($before, ItineraryItem::orderBy('id')->get(['id', 'itinerary_day_id', 'sort_order'])->toArray());
    }

    public function test_an_activity_can_move_to_the_end_of_another_day(): void
    {
        [$one, $two] = [$this->day('2027-03-01'), $this->day('2027-03-02')];
        $item = $this->item($one, ['title' => 'A']);
        $this->item($two, ['title' => 'B']);

        $this->patchJson($this->url("/items/{$item}"), ['itinerary_day_id' => $two])->assertOk()
            ->assertJsonPath('data.itinerary_day_id', $two)->assertJsonPath('data.sort_order', 2);
        $this->patchJson($this->url("/items/{$item}"), ['itinerary_day_id' => 999999])->assertJsonValidationErrors('itinerary_day_id');
    }

    public function test_days_and_items_of_another_trip_are_not_found(): void
    {
        $day = $this->day('2027-03-01');
        $item = $this->item($day, ['title' => 'A']);
        $other = Trip::factory()->create(['host_id' => $this->trip->host_id]);
        $base = "/api/v1/trips/{$other->id}/itinerary";

        $this->patchJson("{$base}/days/{$day}", ['title' => 'x'])->assertNotFound();
        $this->postJson("{$base}/days/{$day}/items", ['title' => 'x'])->assertNotFound();
        $this->patchJson("{$base}/items/{$item}", ['title' => 'x'])->assertNotFound();
        $this->deleteJson("{$base}/items/{$item}")->assertNotFound();
    }

    public function test_completed_trips_have_a_read_only_itinerary(): void
    {
        $day = $this->day('2027-03-01');
        $item = $this->item($day, ['title' => 'A']);
        $this->trip->forceFill(['status' => TripStatus::Completed])->save();

        $this->getJson($this->url())->assertOk()->assertJsonCount(1, 'data.0.items');
        $this->postJson($this->url('/days'), ['date' => '2027-03-02'])->assertUnprocessable();
        $this->patchJson($this->url("/days/{$day}"), ['title' => 'x'])->assertUnprocessable();
        $this->deleteJson($this->url("/days/{$day}"))->assertUnprocessable();
        $this->postJson($this->url("/days/{$day}/items"), ['title' => 'x'])->assertUnprocessable();
        $this->patchJson($this->url("/items/{$item}"), ['title' => 'x'])->assertUnprocessable();
        $this->deleteJson($this->url("/items/{$item}"))->assertUnprocessable();
        $this->putJson($this->url('/order'), ['days' => [['id' => $day, 'item_ids' => [$item]]]])->assertUnprocessable();
    }

    public function test_removing_a_day_removes_its_activities(): void
    {
        $day = $this->day('2027-03-01');
        $this->item($day, ['title' => 'A']);

        $this->deleteJson($this->url("/days/{$day}"))->assertOk();
        $this->assertDatabaseCount('itinerary_items', 0);
    }

    public function test_trips_accept_a_valid_timezone(): void
    {
        $url = "/api/v1/trips/{$this->trip->id}";
        $this->patchJson($url, ['timezone' => 'Asia/Manila'])->assertOk()->assertJsonPath('data.timezone', 'Asia/Manila');
        $this->patchJson($url, ['timezone' => 'Mars/Base'])->assertJsonValidationErrors('timezone');
    }

    private function day(string $date, array $data = []): int
    {
        return $this->postJson($this->url('/days'), ['date' => $date, ...$data])->assertCreated()->json('data.id');
    }

    private function item(int $day, array $data): int
    {
        return $this->postJson($this->url("/days/{$day}/items"), $data)->assertCreated()->json('data.id');
    }

    private function place(string $name): int
    {
        return $this->postJson($this->placesUrl(), ['name' => $name])->assertCreated()->json('data.id');
    }

    private function placesUrl(string $suffix = ''): string
    {
        return "/api/v1/trips/{$this->trip->id}/places{$suffix}";
    }

    private function url(string $suffix = ''): string
    {
        return "/api/v1/trips/{$this->trip->id}/itinerary{$suffix}";
    }
}
