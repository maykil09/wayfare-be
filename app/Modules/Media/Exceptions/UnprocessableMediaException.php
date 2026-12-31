<?php

namespace App\Modules\Media\Exceptions;

use RuntimeException;

/**
 * The file itself is the problem, so trying again will not help.
 */
class UnprocessableMediaException extends RuntimeException {}
