<?php

namespace App\Modules\Media\Enums;

/**
 * Describes the background processing only: the original can be viewed in every status.
 */
enum MediaStatus: string
{
    case Processing = 'processing';
    case Ready = 'ready';
    case Failed = 'failed';
}
