<?php

namespace App\Modules\Places\Http\Requests;

use App\Modules\Places\Enums\PlaceCategory;
use App\Modules\Places\Enums\PlaceSource;
use App\Shared\Http\Requests\ApiFormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class StoreTripPlaceRequest extends ApiFormRequest
{
    public function authorize(): bool
    {
        // Throws, so a private trip stays a 404 for people who cannot see it.
        Gate::authorize('participate', $this->route('trip'));

        return true;
    }

    /**
     * Without a source the place is manual: picked on the map or typed in.
     *
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'source' => ['sometimes', Rule::enum(PlaceSource::class)],
            'external_id' => [
                'required_if:source,photon',
                Rule::prohibitedIf($this->input('source', PlaceSource::Manual->value) === PlaceSource::Manual->value),
                'string',
                'regex:/\A[NWR]:[0-9]{1,20}\z/',
            ],
            'name' => ['required', 'string', 'max:255'],
            'address' => ['nullable', 'string', 'max:500'],
            'description' => ['nullable', 'string', 'max:5000'],
            'category' => ['sometimes', Rule::enum(PlaceCategory::class)],
            'latitude' => ['nullable', 'required_with:longitude', 'required_if:source,photon', 'numeric', 'between:-90,90'],
            'longitude' => ['nullable', 'required_with:latitude', 'required_if:source,photon', 'numeric', 'between:-180,180'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ];
    }
}
