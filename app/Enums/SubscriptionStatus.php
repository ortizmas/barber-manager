<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

enum SubscriptionStatus: string implements HasColor, HasLabel
{
    case Scheduled = 'scheduled';
    case Active = 'active';
    case Expired = 'expired';
    case Canceled = 'canceled';
    case Replaced = 'replaced';

    public function getLabel(): string
    {
        return match ($this) {
            self::Scheduled => 'Programada',
            self::Active => 'Vigente',
            self::Expired => 'Encerrada',
            self::Canceled => 'Cancelada',
            self::Replaced => 'Substituída',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Scheduled => 'info',
            self::Active => 'success',
            self::Expired, self::Replaced => 'gray',
            self::Canceled => 'danger',
        };
    }
}
