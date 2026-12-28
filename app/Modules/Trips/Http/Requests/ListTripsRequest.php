<?php

namespace App\Modules\Trips\Http\Requests;

use App\Modules\Trips\Enums\TripStatus;
use App\Shared\Http\Requests\ApiFormRequest;
use Illuminate\Validation\Rule;

class ListTripsRequest extends ApiFormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'status' => ['nullable', Rule::enum(TripStatus::class)],
            'search' => ['nullable', 'string', 'max:100'],
            'per_page' => ['nullable', 'integer', 'between:1,100'],
            'page' => ['nullable', 'integer', 'min:1'],
        ];
    }
}
