<?php

namespace App\Modules\Itinerary\Http\Requests;

use App\Shared\Http\Requests\ApiFormRequest;
use Closure;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Validator;

class SaveItineraryItemRequest extends ApiFormRequest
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
        $updating = $this->isMethod('PATCH');

        return [
            // A new activity for a place can take the place's name.
            'title' => [...($updating ? ['sometimes', 'required'] : ['nullable', 'required_without:trip_place_id']), 'string', 'max:255'],
            'trip_place_id' => ['sometimes', 'nullable', 'integer', 'min:1'],
            'description' => ['sometimes', 'nullable', 'string', 'max:5000'],
            'start_time' => ['sometimes', 'nullable', 'date_format:H:i'],
            'end_time' => ['sometimes', 'nullable', 'date_format:H:i'],
            ...($updating ? ['itinerary_day_id' => ['sometimes', 'required', 'integer', 'min:1']] : []),
        ];
    }

    /**
     * Either time may be sent alone, so compare against the stored value of the other.
     *
     * @return list<Closure>
     */
    public function after(): array
    {
        return [function (Validator $validator): void {
            if ($validator->errors()->isNotEmpty() || ! $this->hasAny(['start_time', 'end_time'])) {
                return;
            }

            $item = $this->route('itineraryItem');
            $start = $this->exists('start_time') ? $this->input('start_time') : $item?->start_time;
            $end = $this->exists('end_time') ? $this->input('end_time') : $item?->end_time;

            if ($end !== null && $start === null) {
                $validator->errors()->add('start_time', 'A start time is required when an end time is set.');
            } elseif ($end !== null && $end <= $start) {
                $validator->errors()->add('end_time', 'The end time must be after the start time.');
            }
        }];
    }
}
