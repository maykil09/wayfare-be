<?php

namespace App\Modules\Itinerary\Http\Requests;

use App\Shared\Http\Requests\ApiFormRequest;
use Illuminate\Support\Facades\Gate;

class ReorderItineraryRequest extends ApiFormRequest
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
            'days' => ['required', 'array', 'list', 'max:366'],
            'days.*.id' => ['required', 'integer', 'distinct'],
            'days.*.item_ids' => ['present', 'array', 'list', 'max:500'],
            'days.*.item_ids.*' => ['required', 'integer'],
        ];
    }
}
