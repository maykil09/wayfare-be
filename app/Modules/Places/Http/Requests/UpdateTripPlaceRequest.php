<?php

namespace App\Modules\Places\Http\Requests;

use App\Modules\Places\Enums\PlaceCategory;
use App\Modules\Places\Enums\TripPlaceStatus;
use App\Shared\Http\Requests\ApiFormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class UpdateTripPlaceRequest extends ApiFormRequest
{
    public function authorize(): bool
    {
        Gate::authorize('update', $this->route('tripPlace'));

        // Approving places is the host's decision.
        if ($this->has('status')) {
            Gate::authorize('manage', $this->route('trip'));
        }

        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'name' => ['sometimes', 'required', 'string', 'max:255'],
            'address' => ['sometimes', 'nullable', 'string', 'max:500'],
            'description' => ['sometimes', 'nullable', 'string', 'max:5000'],
            'category' => ['sometimes', Rule::enum(PlaceCategory::class)],
            // Coordinates move, or are cleared, only as a pair.
            'latitude' => ['present_with:longitude', 'required_with:longitude', 'nullable', 'numeric', 'between:-90,90'],
            'longitude' => ['present_with:latitude', 'required_with:latitude', 'nullable', 'numeric', 'between:-180,180'],
            'notes' => ['sometimes', 'nullable', 'string', 'max:2000'],
            'status' => ['sometimes', Rule::enum(TripPlaceStatus::class)],
        ];
    }
}
