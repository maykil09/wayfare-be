<?php

namespace App\Modules\Itinerary\Http\Requests;

use App\Shared\Http\Requests\ApiFormRequest;
use Illuminate\Support\Facades\Gate;

class ShowItineraryRequest extends ApiFormRequest
{
    public function authorize(): bool
    {
        Gate::authorize('participate', $this->route('trip'));

        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return ['date' => ['nullable', 'date_format:Y-m-d']];
    }
}
