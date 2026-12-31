<?php

namespace Tests\Feature\Media;

use App\Models\User;
use App\Modules\Media\Jobs\ProcessMedia;
use App\Modules\Media\Models\MediaItem;
use App\Modules\Media\Services\MediaProcessor;
use App\Modules\Trips\Enums\TripStatus;
use App\Modules\Trips\Models\Trip;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class AlbumsAndMediaTest extends TestCase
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
        config(['media.disk' => 'local']);
        Storage::fake('local');
        $this->member = User::factory()->create();
        $this->trip = Trip::factory()->withMember($this->member)->create(['timezone' => 'Asia/Manila']);
        $this->albumId = $this->actingAs($this->member)->postJson($this->url('/albums'), ['name' => 'Day 1'])->assertCreated()->json('data.id');
    }

    protected function tearDown(): void
    {
        array_map(unlink(...), array_filter($this->temporaryFiles, file_exists(...)));
        parent::tearDown();
    }

    public function test_an_uploaded_photo_gets_a_thumbnail_and_becomes_the_cover(): void
    {
        $id = $this->upload($this->image('jpeg', 1600, 800), 'Beach día.jpg')->assertCreated()
            ->assertJsonPath('data.type', 'image')->assertJsonPath('data.file_name', 'Beach día.jpg')->json('data.id');

        $media = $this->getJson($this->url("/media/{$id}"))->assertOk()
            ->assertJsonPath('data.status', 'ready')
            ->assertJsonPath('data.width', 1600)
            ->assertJsonPath('data.uploaded_by.id', $this->member->id)
            ->json('data');
        $this->assertSame([640, 320], array_slice(getimagesizefromstring($this->contents($media['thumbnail_url'])), 0, 2));

        $this->getJson($this->url('/albums'))->assertOk()
            ->assertJsonPath('data.0.media_count', 1)
            ->assertJsonPath('data.0.cover_url', $media['thumbnail_url']);
    }

    public function test_every_accepted_image_format_can_be_processed(): void
    {
        foreach (['png', 'webp', 'gif'] as $format) {
            $id = $this->upload($this->image($format, 50, 40))->assertCreated()->json('data.id');
            $this->getJson($this->url("/media/{$id}"))->assertJsonPath('data.status', 'ready');
        }
    }

    public function test_sideways_photos_are_turned_and_dated_in_the_trip_timezone(): void
    {
        $id = $this->upload($this->withExif($this->image('jpeg', 200, 100), 6, '2027:03:01 08:30:00'))->json('data.id');

        $media = $this->getJson($this->url("/media/{$id}"))
            ->assertJsonPath('data.width', 100)->assertJsonPath('data.height', 200)
            ->assertJsonPath('data.taken_at', '2027-03-01T00:30:00.000000Z')
            ->json('data');
        $thumbnail = imagecreatefromstring($this->contents($media['thumbnail_url']));
        $this->assertSame([100, 200], [imagesx($thumbnail), imagesy($thumbnail)]);
        // The source is red on the left; turned clockwise, red ends up at the top.
        $this->assertGreaterThan(200, imagecolorsforindex($thumbnail, imagecolorat($thumbnail, 50, 20))['red']);
        $this->assertLessThan(60, imagecolorsforindex($thumbnail, imagecolorat($thumbnail, 50, 180))['red']);
    }

    public function test_videos_get_a_poster_and_support_seeking(): void
    {
        $path = $this->temporaryPath('mp4');
        if (Process::run(['ffmpeg', '-v', 'error', '-y', '-f', 'lavfi', '-i', 'testsrc=size=320x240:rate=10:duration=3', '-pix_fmt', 'yuv420p', $path])->failed()) {
            $this->markTestSkipped('Requires ffmpeg; run inside the app container.');
        }

        $id = $this->upload($path)->assertCreated()->assertJsonPath('data.type', 'video')->json('data.id');
        $media = $this->getJson($this->url("/media/{$id}"))
            ->assertJsonPath('data.status', 'ready')->assertJsonPath('data.duration_seconds', 3)->assertJsonPath('data.width', 320)->json('data');

        $this->assertSame(320, getimagesizefromstring($this->contents($media['thumbnail_url']))[0]);
        $this->get($media['url'], ['Range' => 'bytes=0-99'])->assertStatus(206)
            ->assertHeader('Content-Length', '100')->assertHeader('Content-Type', 'video/mp4');
    }

    public function test_content_decides_what_is_accepted_not_the_name(): void
    {
        $html = $this->temporaryPath('jpg');
        file_put_contents($html, '<html><script>alert(1)</script></html>');
        $svg = $this->temporaryPath('svg');
        file_put_contents($svg, '<svg xmlns="http://www.w3.org/2000/svg"></svg>');
        $truncated = $this->temporaryPath('jpg');
        file_put_contents($truncated, substr(file_get_contents($this->image('jpeg', 50, 50)), 0, 20));

        foreach ([$html, $svg, $truncated] as $file) {
            $this->upload($file, 'photo.jpg')->assertUnprocessable()->assertJsonValidationErrors('file');
        }

        config(['media.max_image_pixels' => 1000]);
        $this->upload($this->image('jpeg', 50, 50))->assertJsonValidationErrors('file');
        config(['media.max_image_pixels' => 50_000_000, 'media.max_image_kilobytes' => 0]);
        $this->upload($this->image('jpeg', 50, 50))->assertJsonValidationErrors('file');
        $this->postJson($this->url("/albums/{$this->albumId}/media"))->assertJsonValidationErrors('file');

        $this->assertSame([], Storage::disk('local')->allFiles());
    }

    public function test_damaged_files_are_marked_failed_but_stay_viewable(): void
    {
        $path = $this->image('png', 300, 300);
        file_put_contents($path, substr(file_get_contents($path), 0, 60));

        $id = $this->upload($path)->assertCreated()->json('data.id');
        $media = $this->getJson($this->url("/media/{$id}"))->assertJsonPath('data.status', 'failed')->assertJsonPath('data.thumbnail_url', null)->json('data');
        $this->get($media['url'])->assertOk();
    }

    public function test_file_links_work_without_a_login_but_cannot_be_altered_or_outlive_their_expiry(): void
    {
        $id = $this->upload($this->image('jpeg', 50, 50))->json('data.id');
        $this->upload($this->image('jpeg', 50, 50));
        $url = $this->getJson($this->url("/media/{$id}"))->json('data.url');
        $this->app['auth']->forgetGuards();

        $this->get($url)->assertOk()->assertHeader('Content-Type', 'image/jpeg');
        $this->get(str_replace("/media/{$id}/", '/media/'.($id + 1).'/', $url))->assertForbidden();
        $this->get(strtok($url, '?'))->assertForbidden();

        $this->travel(3)->hours();
        $this->get($url)->assertForbidden();
    }

    public function test_only_trip_members_can_use_albums_even_on_public_trips(): void
    {
        $id = $this->upload($this->image('jpeg', 50, 50))->json('data.id');
        $this->actingAs(User::factory()->create());

        foreach (['private' => 404, 'public' => 403] as $visibility => $status) {
            $this->trip->update(['visibility' => $visibility]);
            $this->getJson($this->url('/albums'))->assertStatus($status);
            $this->postJson($this->url('/albums'), ['name' => 'x'])->assertStatus($status);
            $this->getJson($this->url('/media'))->assertStatus($status);
            $this->getJson($this->url("/media/{$id}"))->assertStatus($status);
            $this->deleteJson($this->url("/media/{$id}"))->assertStatus($status);
            $this->upload($this->image('jpeg', 50, 50))->assertStatus($status);
        }
    }

    public function test_uploaders_and_the_host_can_delete_media_and_its_files(): void
    {
        $mine = $this->upload($this->image('jpeg', 50, 50))->json('data.id');
        $this->actingAs($this->trip->host);
        $hosts = $this->upload($this->image('jpeg', 50, 50))->json('data.id');
        $this->assertCount(4, Storage::disk('local')->allFiles());

        $this->actingAs($this->member)->deleteJson($this->url("/media/{$hosts}"))->assertForbidden();
        $this->deleteJson($this->url("/media/{$mine}"))->assertOk();
        $this->assertCount(2, Storage::disk('local')->allFiles());

        $this->trip->members()->where('user_id', $this->member->id)->update(['user_id' => User::factory()->create()->id]);
        $this->actingAs($this->trip->host)->deleteJson($this->url("/media/{$hosts}"))->assertOk();
        $this->assertSame([], Storage::disk('local')->allFiles());
    }

    public function test_albums_with_other_peoples_uploads_can_only_be_deleted_by_the_host(): void
    {
        $album = $this->url("/albums/{$this->albumId}");
        $this->upload($this->image('jpeg', 50, 50));
        $this->actingAs($this->trip->host);
        $this->upload($this->image('jpeg', 50, 50));

        $this->actingAs($this->member)->patchJson($album, ['name' => 'Renamed'])->assertOk()->assertJsonPath('data.name', 'Renamed');
        $this->deleteJson($album)->assertForbidden();
        $this->actingAs($this->trip->host)->deleteJson($album)->assertOk();
        $this->assertDatabaseCount('media', 0);
        $this->assertSame([], Storage::disk('local')->allFiles());

        $hostAlbum = $this->postJson($this->url('/albums'), ['name' => 'Host'])->json('data.id');
        $this->actingAs($this->member)->patchJson($this->url("/albums/{$hostAlbum}"), ['name' => 'x'])->assertForbidden();
    }

    public function test_completed_trips_still_accept_memories(): void
    {
        $this->trip->forceFill(['status' => TripStatus::Completed])->save();

        $this->postJson($this->url('/albums'), ['name' => 'Afterwards'])->assertCreated();
        $this->upload($this->image('jpeg', 50, 50))->assertCreated();
    }

    public function test_media_can_be_filtered_and_paginated(): void
    {
        $this->upload($this->image('jpeg', 50, 50));
        $second = $this->upload($this->image('jpeg', 50, 50))->json('data.id');
        $empty = $this->postJson($this->url('/albums'), ['name' => 'Empty'])->json('data.id');

        $this->getJson($this->url('/media?per_page=1'))->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $second)->assertJsonPath('meta.total', 2);
        $this->getJson($this->url('/media?type=video'))->assertJsonCount(0, 'data');
        $this->getJson($this->url("/media?album_id={$empty}"))->assertJsonCount(0, 'data');
        $this->getJson($this->url("/media?album_id={$this->albumId}"))->assertJsonCount(2, 'data');
    }

    public function test_albums_and_media_of_another_trip_are_not_found(): void
    {
        $id = $this->upload($this->image('jpeg', 50, 50))->json('data.id');
        $other = Trip::factory()->create(['host_id' => $this->member->id]);

        $this->patchJson("/api/v1/trips/{$other->id}/albums/{$this->albumId}", ['name' => 'x'])->assertNotFound();
        $this->getJson("/api/v1/trips/{$other->id}/media/{$id}")->assertNotFound();
        $this->deleteJson("/api/v1/trips/{$other->id}/media/{$id}")->assertNotFound();
    }

    public function test_media_deleted_during_processing_leaves_no_thumbnail_behind(): void
    {
        Queue::fake();
        $this->upload($this->image('jpeg', 50, 50));
        $media = MediaItem::first();
        MediaItem::query()->delete();

        (new ProcessMedia($media))->handle(app(MediaProcessor::class));
        $this->assertSame([$media->storage_path], Storage::disk('local')->allFiles());
    }

    public function test_uploads_stuck_in_processing_are_eventually_marked_failed(): void
    {
        Queue::fake();
        $this->upload($this->image('jpeg', 50, 50));
        $this->artisan('media:fail-stuck');
        $this->assertSame('processing', MediaItem::first()->status->value);

        $this->travel(7)->hours();
        $this->artisan('media:fail-stuck');
        $this->assertSame('failed', MediaItem::first()->status->value);
    }

    private function url(string $suffix): string
    {
        return "/api/v1/trips/{$this->trip->id}{$suffix}";
    }

    private function upload(string $path, ?string $name = null): TestResponse
    {
        // A real upload rather than UploadedFile::fake(), which reports whatever type its name implies.
        return $this->post($this->url("/albums/{$this->albumId}/media"), [
            'file' => new UploadedFile($path, $name ?? basename($path), null, null, true),
        ], ['Accept' => 'application/json']);
    }

    private function contents(string $url): string
    {
        return $this->get($url)->assertOk()->baseResponse->getFile()->getContent();
    }

    /**
     * Red on the left half, blue on the right.
     */
    private function image(string $format, int $width, int $height): string
    {
        $image = imagecreatetruecolor($width, $height);
        imagefilledrectangle($image, 0, 0, intdiv($width, 2), $height, imagecolorallocate($image, 255, 0, 0));
        imagefilledrectangle($image, intdiv($width, 2), 0, $width, $height, imagecolorallocate($image, 0, 0, 255));
        $path = $this->temporaryPath($format);
        ("image{$format}")($image, $path);

        return $path;
    }

    private function withExif(string $path, int $orientation, string $takenAt): string
    {
        // Little-endian TIFF: IFD0 with the orientation and a pointer to an EXIF block with the date.
        $tiff = "II*\0".pack('V', 8)
            .pack('v', 2)
            .pack('vvVvv', 0x0112, 3, 1, $orientation, 0)
            .pack('vvVV', 0x8769, 4, 1, 38)
            .pack('V', 0)
            .pack('v', 1)
            .pack('vvVV', 0x9003, 2, 20, 56)
            .pack('V', 0)
            .$takenAt."\0";
        $segment = "Exif\0\0".$tiff;
        $jpeg = file_get_contents($path);
        file_put_contents($path, substr($jpeg, 0, 2)."\xFF\xE1".pack('n', strlen($segment) + 2).$segment.substr($jpeg, 2));

        return $path;
    }

    private function temporaryPath(string $extension): string
    {
        return $this->temporaryFiles[] = sys_get_temp_dir().'/'.uniqid('upload', true).'.'.$extension;
    }
}
