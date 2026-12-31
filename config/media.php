<?php

return [
    // Must be private: "local", "s3", or "cloudinary".
    'disk' => env('MEDIA_DISK', 'local'),

    'cloudinary' => [
        'url' => env('CLOUDINARY_URL'),
        'cloud_name' => env('CLOUDINARY_CLOUD_NAME'),
        'api_key' => env('CLOUDINARY_API_KEY'),
        'api_secret' => env('CLOUDINARY_API_SECRET'),
        'folder' => env('CLOUDINARY_FOLDER', 'wayfare'),
    ],

    // PHP and nginx have their own upload limits; raise those too if you raise these.
    'max_image_kilobytes' => 20 * 1024,
    'max_video_kilobytes' => 100 * 1024,

    // Decoding needs about 4 bytes of memory per pixel, whatever the file size.
    'max_image_pixels' => 50_000_000,

    'thumbnail_size' => 640,
];
