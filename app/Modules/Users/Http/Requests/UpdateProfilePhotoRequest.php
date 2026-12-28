<?php

namespace App\Modules\Users\Http\Requests;

use App\Shared\Http\Requests\ApiFormRequest;

class UpdateProfilePhotoRequest extends ApiFormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'photo' => ['required', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
        ];
    }
}
