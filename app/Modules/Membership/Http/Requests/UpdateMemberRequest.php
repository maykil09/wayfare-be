<?php

namespace App\Modules\Membership\Http\Requests;

use App\Modules\Membership\Enums\TripRole;
use App\Shared\Http\Requests\ApiFormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class UpdateMemberRequest extends ApiFormRequest
{
    public function authorize(): bool
    {
        // Throws, so a private trip stays a 404 for people who cannot see it.
        Gate::authorize('manage', $this->route('trip'));

        return true;
    }

    /**
     * A trip always has exactly one host, so the only role change is handing hosting over.
     *
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return ['role' => ['required', Rule::in([TripRole::Host->value])]];
    }
}
