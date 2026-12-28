<?php

namespace App\Modules\Places\Models;

use App\Modules\Places\Enums\PlaceCategory;
use App\Modules\Places\Enums\PlaceSource;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['external_id', 'name', 'description', 'address', 'category', 'latitude', 'longitude', 'source', 'created_by'])]
#[Hidden(['location'])]
class Place extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'category' => PlaceCategory::class,
            'source' => PlaceSource::class,
            'latitude' => 'float',
            'longitude' => 'float',
        ];
    }
}
