<?php

namespace Tests\Feature\Places;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class PlaceSearchTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        Sleep::fake();
        $this->actingAs(User::factory()->create());
    }

    public function test_results_are_normalized_and_nothing_is_saved(): void
    {
        Http::fake(['photon.komoot.io/api*' => Http::response(['features' => [$this->feature()]])]);

        $this->getJson('/api/v1/places/search?query=Magellan')->assertOk()->assertExactJson([
            'success' => true,
            'message' => 'Places retrieved successfully.',
            'data' => [[
                'source' => 'photon',
                'external_id' => 'N:4089438971',
                'name' => 'The Cross of Magellan',
                'address' => 'Magallanes Street, Cebu City, Central Visayas, Philippines',
                'category' => 'attraction',
                'latitude' => 10.2935182,
                'longitude' => 123.9019395,
            ]],
        ]);
        $this->assertDatabaseCount('places', 0);
    }

    public function test_repeated_searches_are_cached(): void
    {
        Http::fake(['*' => Http::response(['features' => [$this->feature()]])]);

        $this->getJson('/api/v1/places/search?query=Magellan&latitude=10.31&longitude=123.91')->assertOk();
        $this->getJson('/api/v1/places/search?query=magellan&latitude=10.29&longitude=123.88')->assertOk()->assertJsonCount(1, 'data');

        Http::assertSentCount(1);
        Http::assertSent(fn (Request $request) => $request['q'] === 'magellan' && $request['lat'] == 10.3 && $request['lon'] == 123.9);
    }

    public function test_unusable_and_repeated_features_are_dropped(): void
    {
        Http::fake(['*' => Http::response(['features' => [
            ['properties' => ['name' => 'No coordinates', 'osm_type' => 'N', 'osm_id' => 1]],
            $this->feature(['name' => null, 'street' => null]),
            $this->feature(['name' => null, 'housenumber' => '12', 'osm_id' => 5]),
            $this->feature(),
            $this->feature(),
        ]])]);

        $this->getJson('/api/v1/places/search?query=cross')->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.name', '12 Magallanes Street');
    }

    #[DataProvider('categories')]
    public function test_openstreetmap_tags_map_to_categories(string $key, string $value, string $expected): void
    {
        Http::fake(['*' => Http::response(['features' => [$this->feature(['osm_key' => $key, 'osm_value' => $value])]])]);

        $this->getJson('/api/v1/places/search?query=place')->assertJsonPath('data.0.category', $expected);
    }

    public static function categories(): array
    {
        return [
            ['amenity', 'restaurant', 'restaurant'],
            ['amenity', 'cafe', 'cafe'],
            ['natural', 'beach', 'beach'],
            ['tourism', 'hotel', 'accommodation'],
            ['building', 'apartment', 'other'],
            ['tourism', 'theme_park', 'activity'],
            ['historic', 'memorial', 'attraction'],
            ['place', 'city', 'other'],
        ];
    }

    #[DataProvider('failures')]
    public function test_provider_failures_are_clean_errors_and_not_cached(int $providerStatus, int $expected): void
    {
        $status = $providerStatus;
        Http::fake(function () use (&$status) {
            return Http::response($status === 200 ? ['features' => []] : ['message' => 'internal detail'], $status);
        });

        $response = $this->getJson('/api/v1/places/search?query=cebu')->assertStatus($expected)->assertJsonPath('code', 'EXTERNAL_API_ERROR');
        $this->assertStringNotContainsString('internal detail', $response->getContent());

        $status = 200;
        $this->getJson('/api/v1/places/search?query=cebu')->assertOk()->assertJsonPath('data', []);
    }

    public static function failures(): array
    {
        return ['bad request' => [400, 502], 'throttled' => [429, 503], 'outage' => [500, 502]];
    }

    public function test_timeouts_are_reported_cleanly(): void
    {
        Http::fake(['*' => Http::failedConnection()]);

        $this->getJson('/api/v1/places/search?query=cebu')->assertStatus(504);
    }

    public function test_parameters_are_validated_first(): void
    {
        Http::fake();
        $this->getJson('/api/v1/places/search?query=a')->assertJsonValidationErrors('query');
        $this->getJson('/api/v1/places/search?query=ab&latitude=10')->assertJsonValidationErrors('longitude');
        $this->getJson('/api/v1/places/search?query=ab&latitude=91&longitude=0')->assertJsonValidationErrors('latitude');
        Http::assertNothingSent();
    }

    public function test_search_has_its_own_rate_limit(): void
    {
        Http::fake(['*' => Http::response(['features' => []])]);

        foreach (range(1, 60) as $i) {
            $this->getJson('/api/v1/places/search?query=cebu')->assertOk();
        }
        $this->getJson('/api/v1/places/search?query=cebu')->assertTooManyRequests();
        $this->getJson('/api/v1/trips')->assertOk();
    }

    public function test_guests_cannot_search(): void
    {
        $this->app['auth']->forgetGuards();
        $this->getJson('/api/v1/places/search?query=cebu')->assertUnauthorized();
    }

    private function feature(array $properties = []): array
    {
        return [
            'geometry' => ['type' => 'Point', 'coordinates' => [123.9019395, 10.2935182]],
            'properties' => array_filter([
                'osm_type' => 'N', 'osm_id' => 4089438971, 'osm_key' => 'historic', 'osm_value' => 'memorial',
                'name' => 'The Cross of Magellan', 'street' => 'Magallanes Street', 'city' => 'Cebu City',
                'state' => 'Central Visayas', 'country' => 'Philippines', ...$properties,
            ], fn ($value) => $value !== null),
        ];
    }
}
