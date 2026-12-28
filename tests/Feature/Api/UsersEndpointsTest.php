<?php

namespace Tests\Feature\Api;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class UsersEndpointsTest extends TestCase
{
    use RefreshDatabase;

    public function test_authenticated_user_can_view_and_update_profile(): void
    {
        $user = User::factory()->create([
            'name' => 'Initial Name',
            'email' => 'initial@example.com',
        ]);

        Sanctum::actingAs($user);

        $this->getJson('/api/v1/users/profile')
            ->assertOk()
            ->assertJson([
                'success' => true,
                'data' => [
                    'id' => $user->id,
                    'name' => 'Initial Name',
                    'email' => 'initial@example.com',
                ],
            ]);

        $this->putJson('/api/v1/users/profile', [
            'name' => 'Updated Name',
            'email' => 'updated@example.com',
        ])->assertOk()
            ->assertJson([
                'success' => true,
                'data' => [
                    'name' => 'Updated Name',
                    'email' => 'updated@example.com',
                    'email_verified_at' => null,
                ],
            ]);

        $this->assertNull($user->fresh()->email_verified_at);
    }

    public function test_authenticated_user_can_upload_and_delete_profile_photo(): void
    {
        Storage::fake('public');

        $user = User::factory()->create();
        Sanctum::actingAs($user);

        $uploadResponse = $this->post('/api/v1/users/profile/photo', [
            'photo' => UploadedFile::fake()->image('avatar.jpg', 200, 200),
        ]);

        $uploadResponse->assertOk()
            ->assertJson([
                'success' => true,
                'message' => 'Profile photo updated successfully.',
            ]);

        $storedPath = $user->fresh()->profile_photo;
        $this->assertNotNull($storedPath);
        Storage::disk('public')->assertExists($storedPath);

        $this->deleteJson('/api/v1/users/profile/photo')
            ->assertOk()
            ->assertJson([
                'success' => true,
                'data' => [
                    'profile_photo' => null,
                    'profile_photo_url' => null,
                ],
            ]);

        Storage::disk('public')->assertMissing($storedPath);
    }

    public function test_authenticated_user_can_update_preferences(): void
    {
        $user = User::factory()->create([
            'preferences' => ['theme' => 'light'],
        ]);

        Sanctum::actingAs($user);

        $this->putJson('/api/v1/users/preferences', [
            'timezone' => 'Asia/Manila',
            'currency' => 'PHP',
            'email_notifications' => true,
        ])->assertOk()
            ->assertJson([
                'success' => true,
                'data' => [
                    'preferences' => [
                        'theme' => 'light',
                        'timezone' => 'Asia/Manila',
                        'currency' => 'PHP',
                        'email_notifications' => true,
                    ],
                ],
            ]);
    }

    public function test_authenticated_user_can_update_password(): void
    {
        $user = User::factory()->create([
            'password' => Hash::make('current-password'),
        ]);

        Sanctum::actingAs($user);

        $this->putJson('/api/v1/users/password', [
            'current_password' => 'wrong-password',
            'password' => 'new-password123',
            'password_confirmation' => 'new-password123',
        ])->assertUnprocessable()
            ->assertJsonValidationErrors(['current_password'], 'errors');

        $this->putJson('/api/v1/users/password', [
            'current_password' => 'current-password',
            'password' => 'new-password123',
            'password_confirmation' => 'new-password123',
        ])->assertOk()
            ->assertJson([
                'success' => true,
                'message' => 'Password updated successfully.',
            ]);

        $this->assertTrue(Hash::check('new-password123', $user->fresh()->password));
    }
}
