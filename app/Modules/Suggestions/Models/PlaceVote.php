<?php

namespace App\Modules\Suggestions\Models;

use App\Models\User;
use App\Modules\Places\Models\TripPlace;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['user_id', 'value'])]
class PlaceVote extends Model
{
    public const UP = 1;

    public const DOWN = -1;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['value' => 'integer'];
    }

    public function tripPlace(): BelongsTo
    {
        return $this->belongsTo(TripPlace::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
