<?php

namespace App\Modules\Users\Http\Requests;

use App\Shared\Http\Requests\ApiFormRequest;
use Illuminate\Validation\Rule;

class UpdatePreferencesRequest extends ApiFormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'timezone' => ['sometimes', 'string', 'timezone'],
            'locale' => ['sometimes', 'string', 'max:16'],
            'currency' => ['sometimes', 'string', 'size:3'],
            'theme' => ['sometimes', 'string', Rule::in(['light', 'dark', 'system'])],
            'email_notifications' => ['sometimes', 'boolean'],
        ];
    }
}
