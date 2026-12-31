<?php

namespace App\Modules\Media\Http\Requests;

use App\Modules\Media\Enums\MediaType;
use App\Shared\Http\Requests\ApiFormRequest;
use Closure;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Validator;

class UploadMediaRequest extends ApiFormRequest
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
            // "mimetypes" inspects the content, not the file name.
            'file' => ['bail', 'required', 'file', 'mimetypes:'.implode(',', array_keys(MediaType::EXTENSIONS)), 'max:'.config('media.max_video_kilobytes')],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return ['file.mimetypes' => 'The file must be a JPEG, PNG, WebP or GIF image, or an MP4, MOV or WebM video.'];
    }

    /**
     * @return list<Closure>
     */
    public function after(): array
    {
        return [function (Validator $validator): void {
            if ($validator->errors()->isNotEmpty() || MediaType::fromMimeType($this->file('file')->getMimeType()) !== MediaType::Image) {
                return;
            }

            $maxKilobytes = config('media.max_image_kilobytes');
            $size = @getimagesize($this->file('file')->getRealPath());

            if ($this->file('file')->getSize() > $maxKilobytes * 1024) {
                $validator->errors()->add('file', 'Images must not be larger than '.intdiv($maxKilobytes, 1024).' MB.');
            } elseif ($size === false || $size[0] < 1 || $size[1] < 1) {
                $validator->errors()->add('file', 'The image is damaged or incomplete.');
            } elseif (config('media.max_image_pixels') < $size[0] * $size[1]) {
                $validator->errors()->add('file', 'The image dimensions are too large.');
            }
        }];
    }
}
