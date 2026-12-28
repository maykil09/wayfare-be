<?php

namespace App\Modules\Itinerary\Http\Requests;

use App\Shared\Http\Requests\ApiFormRequest;
use Illuminate\Support\Facades\Gate;

class SaveItineraryDayRequest extends ApiFormRequest
{
    public function authorize(): bool
    {
        // Only the host builds the itinerary. Throws, so a private trip stays a 404 for outsiders.
        Gate::authorize('manage', $this->route('trip'));

        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'date' => [...($this->isMethod('PATCH') ? ['sometimes'] : []), 'required', 'date_format:Y-m-d'],
            'title' => ['sometimes', 'nullable', 'string', 'max:255'],
            'notes' => ['sometimes', 'nullable', 'string', 'max:5000'],
        ];
    }
}
