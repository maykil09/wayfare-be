<?php

namespace App\Modules\Media\Http\Requests;

use App\Modules\Media\Enums\MediaType;
use App\Shared\Http\Requests\ApiFormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class ListMediaRequest extends ApiFormRequest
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
        return [
            'album_id' => ['nullable', 'integer', 'min:1'],
            'type' => ['nullable', Rule::enum(MediaType::class)],
            'per_page' => ['nullable', 'integer', 'between:1,100'],
            'page' => ['nullable', 'integer', 'min:1'],
        ];
    }
}
