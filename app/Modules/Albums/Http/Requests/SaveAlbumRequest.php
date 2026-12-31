<?php

namespace App\Modules\Albums\Http\Requests;

use App\Shared\Http\Requests\ApiFormRequest;
use Illuminate\Support\Facades\Gate;

class SaveAlbumRequest extends ApiFormRequest
{
    public function authorize(): bool
    {
        // Throws, so a private trip stays a 404 for people who cannot see it.
        $this->route('album') === null
            ? Gate::authorize('participate', $this->route('trip'))
            : Gate::authorize('manage', $this->route('album'));

        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'name' => [...($this->isMethod('PATCH') ? ['sometimes'] : []), 'required', 'string', 'max:255'],
            'description' => ['sometimes', 'nullable', 'string', 'max:5000'],
        ];
    }
}
