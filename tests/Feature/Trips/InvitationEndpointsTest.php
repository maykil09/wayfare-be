<?php

namespace Tests\Feature\Trips;

use App\Models\User;
use App\Modules\Invitations\Enums\InvitationStatus;
use App\Modules\Invitations\Models\TripInvitation;
use App\Modules\Invitations\Notifications\TripInvitationNotification;
use App\Modules\Trips\Enums\TripStatus;
use App\Modules\Trips\Models\Trip;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class InvitationEndpointsTest extends TestCase
{
    use RefreshDatabase;

    private Trip $trip;

    private User $invitee;

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
        $this->trip = Trip::factory()->create();
        $this->invitee = User::factory()->create(['email' => 'friend@example.com']);
    }

    public function test_inviting_emails_the_link_and_stores_only_a_hash(): void
    {
        $token = $this->invite('Friend@Example.com');

        $this->assertDatabaseHas('trip_invitations', [
            'invitee_email' => 'friend@example.com',
            'token_hash' => hash('sha256', $token),
            'status' => 'pending',
        ]);
        Notification::assertSentOnDemand(TripInvitationNotification::class, function ($notification, $channels, $notifiable) use ($token) {
            return $notifiable->routes['mail'] === 'friend@example.com'
                && $notification->toMail($notifiable)->actionUrl === "http://localhost:3000/invite/{$token}";
        });
    }

    public function test_only_the_host_can_manage_invitations(): void
    {
        $member = User::factory()->create();
        $this->trip->members()->create(['user_id' => $member->id, 'role' => 'member', 'joined_at' => now()]);

        $this->actingAs($member);
        $this->getJson($this->url())->assertForbidden();
        $this->postJson($this->url(), ['email' => 'x@example.com'])->assertForbidden();
        $this->actingAs($this->invitee)->postJson($this->url(), ['email' => 'x@example.com'])->assertNotFound();
        Notification::assertNothingSent();
    }

    public function test_duplicate_invitations_and_existing_members_are_rejected(): void
    {
        $this->invite();
        $this->postJson($this->url(), ['email' => 'FRIEND@example.com'])->assertConflict();
        $this->postJson($this->url(), ['email' => $this->trip->host->email])->assertConflict();
    }

    public function test_the_link_can_be_opened_without_an_account(): void
    {
        $token = $this->invite();
        $this->app['auth']->forgetGuards();

        $this->getJson("/api/v1/invitations/{$token}")->assertOk()
            ->assertJsonPath('data.trip.name', $this->trip->name)
            ->assertJsonPath('data.status', 'pending');
        $this->postJson("/api/v1/invitations/{$token}/accept")->assertUnauthorized();
        $this->getJson('/api/v1/invitations/'.str_repeat('a', 64))->assertNotFound();
    }

    #[DataProvider('openStatuses')]
    public function test_invitees_can_join_until_the_trip_is_completed(TripStatus $status): void
    {
        $token = $this->invite();
        $this->trip->forceFill(['status' => $status])->save();

        $this->actingAs($this->invitee)->postJson("/api/v1/invitations/{$token}/accept")
            ->assertOk()->assertJsonPath('data.my_role', 'member');

        // Accepting twice neither succeeds nor duplicates the membership.
        $this->postJson("/api/v1/invitations/{$token}/accept")->assertUnprocessable();
        $this->assertSame(2, $this->trip->members()->count());
        $this->assertNotNull(TripInvitation::first()->accepted_at);
    }

    public static function openStatuses(): array
    {
        return [[TripStatus::Planning], [TripStatus::Upcoming], [TripStatus::Ongoing]];
    }

    public function test_completed_trips_reject_invitations_at_creation_resend_and_acceptance(): void
    {
        $token = $this->invite();
        $this->trip->forceFill(['status' => TripStatus::Completed])->save();

        $this->postJson($this->url(), ['email' => 'late@example.com'])->assertUnprocessable();
        $this->postJson($this->url('/'.TripInvitation::first()->id.'/resend'))->assertUnprocessable();
        $this->actingAs($this->invitee)->postJson("/api/v1/invitations/{$token}/accept")->assertUnprocessable();
        $this->assertSame(1, $this->trip->members()->count());
        $this->assertSame(InvitationStatus::Pending, TripInvitation::first()->status);
    }

    public function test_someone_else_cannot_use_a_forwarded_link(): void
    {
        $token = $this->invite();

        $this->actingAs(User::factory()->create());
        $this->postJson("/api/v1/invitations/{$token}/accept")->assertForbidden();
        $this->postJson("/api/v1/invitations/{$token}/reject")->assertForbidden();
    }

    public function test_expired_invitations_cannot_be_accepted_and_can_be_replaced(): void
    {
        $token = $this->invite();
        $this->travel(8)->days();

        $this->getJson("/api/v1/invitations/{$token}")->assertJsonPath('data.status', 'expired');
        $this->actingAs($this->invitee)->postJson("/api/v1/invitations/{$token}/accept")->assertUnprocessable();

        $this->invite();
        $this->assertSame(1, TripInvitation::where('status', 'expired')->count());
    }

    public function test_the_scheduled_command_expires_past_due_invitations(): void
    {
        $this->invite();
        $this->artisan('invitations:expire')->assertSuccessful();
        $this->assertSame(InvitationStatus::Pending, TripInvitation::first()->status);

        $this->travel(8)->days();
        $this->artisan('invitations:expire')->assertSuccessful();
        $this->assertSame(InvitationStatus::Expired, TripInvitation::first()->status);
    }

    public function test_resending_replaces_the_link(): void
    {
        $old = $this->invite();
        $new = $this->tokenFrom($this->postJson($this->url('/'.TripInvitation::first()->id.'/resend'))->assertOk());

        $this->getJson("/api/v1/invitations/{$old}")->assertNotFound();
        $this->actingAs($this->invitee)->postJson("/api/v1/invitations/{$new}/accept")->assertOk();
    }

    public function test_revoked_and_rejected_invitations_cannot_be_accepted(): void
    {
        $revoked = $this->invite();
        $this->deleteJson($this->url('/'.TripInvitation::first()->id))->assertOk()->assertJsonPath('data.status', 'revoked');
        $rejected = $this->invite();

        $this->actingAs($this->invitee);
        $this->postJson("/api/v1/invitations/{$revoked}/accept")->assertUnprocessable();
        $this->postJson("/api/v1/invitations/{$rejected}/reject")->assertOk();
        $this->postJson("/api/v1/invitations/{$rejected}/accept")->assertUnprocessable();
    }

    public function test_invitations_to_a_deleted_trip_are_not_found(): void
    {
        $token = $this->invite();
        $this->trip->delete();

        $this->actingAs($this->invitee)->postJson("/api/v1/invitations/{$token}/accept")->assertNotFound();
    }

    public function test_verified_users_can_answer_received_invitations_without_the_link(): void
    {
        $this->invite();
        $id = TripInvitation::first()->id;

        $this->actingAs(User::factory()->create());
        $this->getJson('/api/v1/invitations')->assertJsonCount(0, 'data');
        $this->postJson("/api/v1/invitations/received/{$id}/accept")->assertNotFound();

        $this->invitee->forceFill(['email_verified_at' => null])->save();
        $this->actingAs($this->invitee);
        $this->getJson('/api/v1/invitations')->assertJsonCount(0, 'data');
        $this->postJson("/api/v1/invitations/received/{$id}/accept")->assertForbidden();

        $this->invitee->forceFill(['email_verified_at' => now()])->save();
        $this->getJson('/api/v1/invitations')->assertJsonCount(1, 'data');
        $this->postJson("/api/v1/invitations/received/{$id}/accept")->assertOk();
    }

    private function url(string $suffix = ''): string
    {
        return "/api/v1/trips/{$this->trip->id}/invitations{$suffix}";
    }

    private function invite(string $email = 'friend@example.com'): string
    {
        return $this->tokenFrom(
            $this->actingAs($this->trip->host)->postJson($this->url(), ['email' => $email])->assertCreated(),
        );
    }

    private function tokenFrom($response): string
    {
        return basename($response->json('data.invite_url'));
    }
}
