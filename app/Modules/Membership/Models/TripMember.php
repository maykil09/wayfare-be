<?php

namespace App\Modules\Membership\Models;

use App\Models\User;
use App\Modules\Membership\Enums\TripRole;
use App\Modules\Membership\Policies\TripMemberPolicy;
use App\Modules\Trips\Models\Trip;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\UsePolicy;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['user_id', 'role', 'joined_at'])]
#[UsePolicy(TripMemberPolicy::class)]
class TripMember extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'role' => TripRole::class,
            'joined_at' => 'datetime',
        ];
    }

    public function trip(): BelongsTo
    {
        return $this->belongsTo(Trip::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
