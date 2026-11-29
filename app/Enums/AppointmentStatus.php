<?php

namespace App\Enums;

enum AppointmentStatus: string
{
    case Scheduled = 'scheduled';
    case Confirmed = 'confirmed';
    case InProgress = 'in_progress';
    case Completed = 'completed';
    case Canceled = 'canceled';
    case NoShow = 'no_show';

    /** @return list<string> */
    public static function occupyingValues(): array
    {
        return [self::Scheduled->value, self::Confirmed->value, self::InProgress->value, self::Completed->value];
    }
}
