<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class PasswordResetLinkTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_email_links_to_the_frontend(): void
    {
        Notification::fake();
        $user = User::factory()->create(['email' => 'a@example.com']);

        $this->postJson('/api/v1/auth/forgot-password', ['email' => 'a@example.com'])->assertOk();

        Notification::assertSentTo($user, ResetPassword::class, fn ($notification) => $notification->toMail($user)->actionUrl
            === "http://localhost:3000/reset-password?token={$notification->token}&email=a%40example.com");
    }

    public function test_unknown_emails_get_the_same_answer(): void
    {
        User::factory()->create(['email' => 'a@example.com']);

        $known = $this->postJson('/api/v1/auth/forgot-password', ['email' => 'a@example.com'])->assertOk();
        $unknown = $this->postJson('/api/v1/auth/forgot-password', ['email' => 'nobody@example.com'])->assertOk();

        $this->assertSame($known->json(), $unknown->json());
    }
}
