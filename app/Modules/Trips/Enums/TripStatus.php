<?php

namespace App\Modules\Trips\Enums;

enum TripStatus: string
{
    case Planning = 'planning';
    case Upcoming = 'upcoming';
    case Ongoing = 'ongoing';
    case Completed = 'completed';

    /**
     * The lifecycle only moves forward, one step at a time.
     */
    public function next(): ?self
    {
        return match ($this) {
            self::Planning => self::Upcoming,
            self::Upcoming => self::Ongoing,
            self::Ongoing => self::Completed,
            self::Completed => null,
        };
    }
}
