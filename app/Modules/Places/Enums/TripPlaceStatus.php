<?php

namespace App\Modules\Places\Enums;

enum TripPlaceStatus: string
{
    case Suggested = 'suggested';
    case Approved = 'approved';
    case Rejected = 'rejected';
}
