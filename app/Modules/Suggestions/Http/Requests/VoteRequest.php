<?php

namespace App\Modules\Suggestions\Http\Requests;

use App\Modules\Suggestions\Models\PlaceVote;
use App\Shared\Http\Requests\ApiFormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class VoteRequest extends ApiFormRequest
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
        return ['value' => ['required', 'integer', Rule::in([PlaceVote::UP, PlaceVote::DOWN])]];
    }
}
