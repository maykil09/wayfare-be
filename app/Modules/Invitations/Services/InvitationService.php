<?php

namespace App\Modules\Invitations\Services;

use App\Models\User;
use App\Modules\Invitations\Enums\InvitationStatus;
use App\Modules\Invitations\Models\TripInvitation;
use App\Modules\Invitations\Notifications\TripInvitationNotification;
use App\Modules\Membership\Services\MembershipService;
use App\Modules\Trips\Models\Trip;
use App\Modules\Trips\Services\TripService;
use App\Shared\Enums\ErrorCode;
use App\Shared\Exceptions\BusinessRuleException;
use App\Shared\Traits\InteractsWithTransactions;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;

class InvitationService
{
    use InteractsWithTransactions;

    private const EXPIRES_AFTER_DAYS = 7;

    public function __construct(
        private readonly TripService $tripService,
        private readonly MembershipService $membershipService,
    ) {}

    /**
     * Only the token's hash is stored, so the plain token is available just this once.
     *
     * @return array{0: TripInvitation, 1: string}
     */
    public function invite(Trip $trip, User $inviter, string $email): array
    {
        $email = strtolower($email);

        [$invitation, $token] = $this->transaction(function () use ($trip, $inviter, $email): array {
            $trip = $this->tripService->lock($trip->id);
            $this->ensureOpen($trip);

            if ($trip->members()->whereRelation('user', 'email', $email)->exists()) {
                throw new BusinessRuleException('This user is already a member of the trip.', 409);
            }

            $trip->invitations()
                ->where('invitee_email', $email)
                ->where('status', InvitationStatus::Pending)
                ->where('expires_at', '<=', now())
                ->update(['status' => InvitationStatus::Expired]);

            if ($trip->invitations()->where('invitee_email', $email)->where('status', InvitationStatus::Pending)->exists()) {
                throw new BusinessRuleException('This person already has a pending invitation. Resend it instead.', 409);
            }

            $token = Str::random(64);

            return [$trip->invitations()->create([
                'inviter_id' => $inviter->id,
                'invitee_email' => $email,
                'token_hash' => TripInvitation::hashToken($token),
                'status' => InvitationStatus::Pending,
                'expires_at' => now()->addDays(self::EXPIRES_AFTER_DAYS),
            ]), $token];
        });

        $this->notify($invitation, $token);

        return [$invitation, $token];
    }

    /**
     * Issues a fresh link and expiry; the previous link stops working.
     *
     * @return array{0: TripInvitation, 1: string}
     */
    public function resend(TripInvitation $invitation): array
    {
        [$invitation, $token] = $this->transaction(function () use ($invitation): array {
            $this->ensureOpen($this->tripService->lock($invitation->trip_id));
            $invitation = TripInvitation::query()->findOrFail($invitation->id);

            $this->ensurePending($invitation);

            $token = Str::random(64);
            $invitation->update([
                'token_hash' => TripInvitation::hashToken($token),
                'expires_at' => now()->addDays(self::EXPIRES_AFTER_DAYS),
            ]);

            return [$invitation, $token];
        });

        $this->notify($invitation, $token);

        return [$invitation, $token];
    }

    public function revoke(TripInvitation $invitation): TripInvitation
    {
        return $this->transaction(function () use ($invitation): TripInvitation {
            $this->tripService->lock($invitation->trip_id);
            $invitation = TripInvitation::query()->findOrFail($invitation->id);
            $this->ensurePending($invitation);
            $invitation->update(['status' => InvitationStatus::Revoked]);

            return $invitation;
        });
    }

    /**
     * Bookkeeping only: validity checks already treat past-due invitations as expired.
     */
    public function expirePastDue(): int
    {
        return TripInvitation::query()
            ->where('status', InvitationStatus::Pending)
            ->where('expires_at', '<=', now())
            ->update(['status' => InvitationStatus::Expired]);
    }

    public function findByToken(string $token): TripInvitation
    {
        return TripInvitation::query()
            ->where('token_hash', TripInvitation::hashToken($token))
            ->whereHas('trip')
            ->with(['trip', 'inviter'])
            ->firstOrFail();
    }

    /**
     * Without a token, a verified email is the only proof an invitation belongs to this user.
     *
     * @return Collection<int, TripInvitation>
     */
    public function pendingFor(User $user): Collection
    {
        if (! $user->hasVerifiedEmail()) {
            return new Collection;
        }

        return TripInvitation::query()
            ->where('invitee_email', strtolower($user->email))
            ->where('status', InvitationStatus::Pending)
            ->where('expires_at', '>', now())
            ->whereHas('trip')
            ->with(['trip', 'inviter'])
            ->latest('id')
            ->get();
    }

    public function findReceived(User $user, int $invitationId): TripInvitation
    {
        abort_unless($user->hasVerifiedEmail(), 403, 'Please verify your email address first.');

        return TripInvitation::query()
            ->where('invitee_email', strtolower($user->email))
            ->findOrFail($invitationId);
    }

    public function accept(TripInvitation $invitation, User $user): Trip
    {
        return $this->transaction(function () use ($invitation, $user): Trip {
            // Locking the trip serialises concurrent accepts and a concurrent "complete".
            $trip = $this->tripService->lock($invitation->trip_id);
            $invitation = $this->lockForRecipient($invitation, $user);

            $this->membershipService->add($trip, $user);
            $invitation->update([
                'status' => InvitationStatus::Accepted,
                'accepted_at' => now(),
            ]);

            return $trip;
        });
    }

    public function reject(TripInvitation $invitation, User $user): void
    {
        $this->transaction(function () use ($invitation, $user): void {
            $this->tripService->lock($invitation->trip_id);
            $this->lockForRecipient($invitation, $user)->update(['status' => InvitationStatus::Rejected]);
        });
    }

    /**
     * Re-reads the invitation under the trip lock. Matching on the token hash too means a
     * link that was replaced by a resend mid-request is no longer honoured.
     */
    private function lockForRecipient(TripInvitation $invitation, User $user): TripInvitation
    {
        $invitation = TripInvitation::query()
            ->where('token_hash', $invitation->token_hash)
            ->findOrFail($invitation->id);

        if (strtolower($user->email) !== $invitation->invitee_email) {
            throw new BusinessRuleException(
                'This invitation was sent to a different email address.',
                403,
                ErrorCode::Unauthorized,
            );
        }

        $this->ensurePending($invitation);

        return $invitation;
    }

    private function ensurePending(TripInvitation $invitation): void
    {
        $status = $invitation->currentStatus();

        if ($status !== InvitationStatus::Pending) {
            throw new BusinessRuleException("This invitation is {$status->value}.");
        }
    }

    private function ensureOpen(Trip $trip): void
    {
        if ($trip->isCompleted()) {
            throw new BusinessRuleException('A completed trip cannot accept new participants.');
        }
    }

    private function notify(TripInvitation $invitation, string $token): void
    {
        $invitation->loadMissing(['trip', 'inviter']);

        Notification::route('mail', $invitation->invitee_email)->notify(new TripInvitationNotification(
            tripName: $invitation->trip->name,
            destination: $invitation->trip->destination,
            inviterName: $invitation->inviter->name,
            url: self::url($token),
            expiresOn: $invitation->expires_at->toFormattedDateString(),
        ));
    }

    public static function url(string $token): string
    {
        return config('app.frontend_url').'/invite/'.$token;
    }
}
