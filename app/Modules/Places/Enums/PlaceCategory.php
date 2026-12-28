<?php

namespace App\Modules\Places\Enums;

enum PlaceCategory: string
{
    case Restaurant = 'restaurant';
    case Cafe = 'cafe';
    case Attraction = 'attraction';
    case Beach = 'beach';
    case Activity = 'activity';
    case Accommodation = 'accommodation';
    case Other = 'other';
}
