<?php

namespace App\Modules\Trips\Http\Requests;

use App\Modules\Trips\Enums\TripVisibility;
use App\Shared\Http\Requests\ApiFormRequest;
use Illuminate\Validation\Rule;

class StoreTripRequest extends ApiFormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:5000'],
            'destination' => ['required', 'string', 'max:255'],
            'start_date' => ['nullable', 'required_with:end_date', 'date_format:Y-m-d'],
            'end_date' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:start_date'],
            'timezone' => ['nullable', 'timezone'],
            'visibility' => ['sometimes', Rule::enum(TripVisibility::class)],
        ];
    }
}
