<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

enum AppointmentStatus: string implements HasLabel
{
    case Scheduled = 'scheduled';
    case Confirmed = 'confirmed';
    case InProgress = 'in_progress';
    case Completed = 'completed';
    case Canceled = 'canceled';
    case NoShow = 'no_show';

    public function getLabel(): string
    {
        return match ($this) {
            self::Scheduled => 'Agendado',
            self::Confirmed => 'Confirmado',
            self::InProgress => 'Em atendimento',
            self::Completed => 'Concluído',
            self::Canceled => 'Cancelado',
            self::NoShow => 'Não compareceu',
        };
    }

    public function color(): string
    {
        return match ($this) {
            self::Scheduled => 'info',
            self::Confirmed, self::Completed => 'success',
            self::InProgress => 'warning',
            self::Canceled => 'gray',
            self::NoShow => 'danger',
        };
    }

    /** @return list<string> */
    public static function occupyingValues(): array
    {
        return [self::Scheduled->value, self::Confirmed->value, self::InProgress->value, self::Completed->value];
    }
}
