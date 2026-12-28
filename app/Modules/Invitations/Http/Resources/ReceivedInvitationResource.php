<?php

namespace App\Modules\Invitations\Http\Resources;

use App\Modules\Invitations\Models\TripInvitation;
use Illuminate\Http\Request;

/**
 * What the invitee sees: the invitation plus enough about the trip to decide.
 *
 * @mixin TripInvitation
 */
class ReceivedInvitationResource extends TripInvitationResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return parent::toArray($request) + [
            'inviter' => ['name' => $this->inviter->name],
            'trip' => [
                'id' => $this->trip->id,
                'name' => $this->trip->name,
                'destination' => $this->trip->destination,
                'start_date' => $this->trip->start_date?->toDateString(),
                'end_date' => $this->trip->end_date?->toDateString(),
                'status' => $this->trip->status->value,
            ],
        ];
    }
}
