<?php

namespace App\Modules\Places\Http\Requests;

use App\Shared\Http\Requests\ApiFormRequest;

class SearchPlacesRequest extends ApiFormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'query' => ['required', 'string', 'min:2', 'max:200'],
            'latitude' => ['nullable', 'required_with:longitude', 'numeric', 'between:-90,90'],
            'longitude' => ['nullable', 'required_with:latitude', 'numeric', 'between:-180,180'],
            'limit' => ['nullable', 'integer', 'between:1,20'],
        ];
    }

    /**
     * @return array{latitude: float, longitude: float}|null
     */
    public function near(): ?array
    {
        return $this->validated('latitude') === null ? null : [
            'latitude' => (float) $this->validated('latitude'),
            'longitude' => (float) $this->validated('longitude'),
        ];
    }
}
