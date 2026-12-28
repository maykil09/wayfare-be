<?php

namespace App\Modules\Invitations\Models;

use App\Models\User;
use App\Modules\Invitations\Enums\InvitationStatus;
use App\Modules\Trips\Models\Trip;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['inviter_id', 'invitee_email', 'token_hash', 'status', 'expires_at', 'accepted_at'])]
#[Hidden(['token_hash'])]
class TripInvitation extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => InvitationStatus::class,
            'expires_at' => 'datetime',
            'accepted_at' => 'datetime',
        ];
    }

    public static function hashToken(string $token): string
    {
        return hash('sha256', $token);
    }

    public function trip(): BelongsTo
    {
        return $this->belongsTo(Trip::class);
    }

    public function inviter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'inviter_id');
    }

    /**
     * The status as of now: a pending invitation past its expiry counts as expired
     * even before the stored value is updated.
     */
    public function currentStatus(): InvitationStatus
    {
        return $this->status === InvitationStatus::Pending && $this->expires_at->isPast()
            ? InvitationStatus::Expired
            : $this->status;
    }
}
