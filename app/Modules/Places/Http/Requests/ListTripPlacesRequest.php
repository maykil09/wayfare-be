<?php

namespace App\Modules\Places\Http\Requests;

use App\Modules\Places\Enums\PlaceCategory;
use App\Modules\Places\Enums\TripPlaceStatus;
use App\Shared\Http\Requests\ApiFormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class ListTripPlacesRequest extends ApiFormRequest
{
    public function authorize(): bool
    {
        // Throws, so a private trip stays a 404 for people who cannot see it.
        Gate::authorize('participate', $this->route('trip'));

        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'category' => ['nullable', Rule::enum(PlaceCategory::class)],
            'status' => ['nullable', Rule::enum(TripPlaceStatus::class)],
        ];
    }
}
