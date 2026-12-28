<?php

namespace App\Modules\Trips\Enums;

enum TripVisibility: string
{
    case Private = 'private';
    case Public = 'public';
}
