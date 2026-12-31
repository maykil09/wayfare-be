<?php

namespace App\Modules\Media\Enums;

enum MediaType: string
{
    case Image = 'image';
    case Video = 'video';

    /**
     * Accepted content types and the extension each is stored with. SVG is left out on
     * purpose because it can contain scripts.
     */
    public const EXTENSIONS = [
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'image/webp' => 'webp',
        'image/gif' => 'gif',
        'video/mp4' => 'mp4',
        'video/quicktime' => 'mov',
        'video/webm' => 'webm',
    ];

    public static function fromMimeType(string $mimeType): self
    {
        return str_starts_with($mimeType, 'video/') ? self::Video : self::Image;
    }
}
