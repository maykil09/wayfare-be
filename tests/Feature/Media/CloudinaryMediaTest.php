<?php

namespace Tests\Feature\Media;

use App\Models\User;
use App\Modules\Media\Enums\MediaType;
use App\Modules\Media\Jobs\ProcessMedia;
use App\Modules\Media\Models\MediaItem;
use App\Modules\Media\Services\CloudinaryMediaClient;
use App\Modules\Trips\Models\Trip;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Queue;
use Mockery;
use Tests\TestCase;

class CloudinaryMediaTest extends TestCase
{
    use RefreshDatabase;

    private User $member;

    private Trip $trip;

    private int $albumId;

    /** @var list<string> */
    private array $temporaryFiles = [];

    protected function setUp(): void
    {
        parent::setUp();
        config([
            'media.disk' => 'cloudinary',
            'media.cloudinary.cloud_name' => 'demo',
            'media.cloudinary.api_key' => '123456',
            'media.cloudinary.api_secret' => 'super-secret',
            'media.cloudinary.url' => null,
        ]);

        $this->member = User::factory()->create();
        $this->trip = Trip::factory()->withMember($this->member)->create(['timezone' => 'Asia/Manila']);
        $this->albumId = $this->actingAs($this->member)
            ->postJson("/api/v1/trips/{$this->trip->id}/albums", ['name' => 'Cloud'])
            ->assertCreated()
            ->json('data.id');
    }

    protected function tearDown(): void
    {
        array_map(unlink(...), array_filter($this->temporaryFiles, file_exists(...)));
        parent::tearDown();
    }

    public function test_cloudinary_upload_is_immediately_ready_and_deletes_from_cloudinary(): void
    {
        Queue::fake([ProcessMedia::class]);

        $publicId = "wayfare/trips/{$this->trip->id}/sample-photo";
        $mock = Mockery::mock(CloudinaryMediaClient::class)->makePartial();
        $mock->shouldReceive('upload')
            ->once()
            ->andReturn([
                'storage_path' => $publicId,
                'thumbnail_path' => $publicId,
                'width' => 1600,
                'height' => 900,
                'duration_seconds' => null,
                'taken_at' => CarbonImmutable::parse('2027-03-01T00:30:00Z'),
            ]);
        $mock->shouldReceive('delete')
            ->once()
            ->with($publicId, MediaType::Image);

        $this->app->instance(CloudinaryMediaClient::class, $mock);

        $path = $this->jpeg();
        $response = $this->post("/api/v1/trips/{$this->trip->id}/albums/{$this->albumId}/media", [
            'file' => new UploadedFile($path, 'sunset.jpg', null, null, true),
        ], ['Accept' => 'application/json'])->assertCreated();

        $media = $response->json('data');
        $this->assertSame('ready', $media['status']);
        $this->assertSame(1600, $media['width']);
        $this->assertSame(900, $media['height']);
        $this->assertStringContainsString('https://res.cloudinary.com/demo/image/authenticated/s--', $media['url']);
        $this->assertStringContainsString('c_limit,h_640,w_640/f_jpg', $media['thumbnail_url']);
        Queue::assertNotPushed(ProcessMedia::class);

        $this->getJson("/api/v1/trips/{$this->trip->id}/albums")
            ->assertOk()
            ->assertJsonPath('data.0.cover_url', $media['thumbnail_url']);

        $this->deleteJson("/api/v1/trips/{$this->trip->id}/media/{$media['id']}")->assertOk();
        $this->assertDatabaseCount('media', 0);
    }

    public function test_cloudinary_client_generates_signed_authenticated_video_urls(): void
    {
        $media = new MediaItem([
            'disk' => 'cloudinary',
            'storage_path' => 'wayfare/trips/1/clip',
            'thumbnail_path' => 'wayfare/trips/1/clip',
            'media_type' => MediaType::Video,
        ]);

        $client = app(CloudinaryMediaClient::class);
        $original = $client->url($media, 'original');
        $thumb = $client->url($media, 'thumbnail');

        $this->assertStringContainsString('https://res.cloudinary.com/demo/video/authenticated/s--', $original);
        $this->assertStringContainsString('https://res.cloudinary.com/demo/video/authenticated/s--', $thumb);
        $this->assertStringContainsString('c_limit,h_640,w_640/f_jpg', $thumb);
    }

    private function jpeg(): string
    {
        $image = imagecreatetruecolor(40, 40);
        $path = $this->temporaryFiles[] = sys_get_temp_dir().'/'.uniqid('cloud', true).'.jpg';
        imagejpeg($image, $path);

        return $path;
    }
}
