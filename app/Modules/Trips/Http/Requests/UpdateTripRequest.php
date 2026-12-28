<?php

namespace App\Modules\Trips\Http\Requests;

use App\Modules\Trips\Enums\TripVisibility;
use App\Shared\Http\Requests\ApiFormRequest;
use Closure;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class UpdateTripRequest extends ApiFormRequest
{
    public function authorize(): bool
    {
        // Throws, so a private trip stays a 404 for people who cannot see it.
        Gate::authorize('manage', $this->route('trip'));

        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'name' => ['sometimes', 'required', 'string', 'max:255'],
            'description' => ['sometimes', 'nullable', 'string', 'max:5000'],
            'destination' => ['sometimes', 'required', 'string', 'max:255'],
            'start_date' => ['sometimes', 'nullable', 'date_format:Y-m-d'],
            'end_date' => ['sometimes', 'nullable', 'date_format:Y-m-d'],
            'timezone' => ['sometimes', 'nullable', 'timezone'],
            'visibility' => ['sometimes', Rule::enum(TripVisibility::class)],
        ];
    }

    /**
     * Either date may be sent alone, so compare against the stored value of the other.
     *
     * @return list<Closure>
     */
    public function after(): array
    {
        return [function (Validator $validator): void {
            if ($validator->errors()->isNotEmpty() || ! $this->hasAny(['start_date', 'end_date'])) {
                return;
            }

            $trip = $this->route('trip');
            $start = $this->exists('start_date') ? $this->input('start_date') : $trip->start_date?->toDateString();
            $end = $this->exists('end_date') ? $this->input('end_date') : $trip->end_date?->toDateString();

            if ($end !== null && $start === null) {
                $validator->errors()->add('start_date', 'A start date is required when an end date is set.');
            } elseif ($end !== null && $end < $start) {
                $validator->errors()->add('end_date', 'The end date must be on or after the start date.');
            }
        }];
    }
}
