<?php

namespace App\Modules\Invitations\Http\Requests;

use App\Shared\Http\Requests\ApiFormRequest;
use Illuminate\Support\Facades\Gate;

class StoreInvitationRequest extends ApiFormRequest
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
        return ['email' => ['required', 'string', 'email', 'max:255']];
    }
}
