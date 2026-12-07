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
    case Expired = 'expired';

    public function getLabel(): string
    {
        return match ($this) {
            self::Scheduled => 'Agendado',
            self::Confirmed => 'Confirmado',
            self::InProgress => 'Em atendimento',
            self::Completed => 'Concluído',
            self::Canceled => 'Cancelado',
            self::NoShow => 'Não compareceu',
            self::Expired => 'Expirado',
        };
    }

    public function color(): string
    {
        return match ($this) {
            self::Scheduled => 'info',
            self::Confirmed, self::Completed => 'success',
            self::InProgress => 'warning',
            self::Canceled, self::Expired => 'gray',
            self::NoShow => 'danger',
        };
    }

    /** @return list<self> */
    public function attendanceTransitions(): array
    {
        return match ($this) {
            self::Scheduled, self::Confirmed => [self::InProgress, self::NoShow],
            self::InProgress => [self::Completed],
            default => [],
        };
    }

    public function calendarActionLabel(): ?string
    {
        return match ($this) {
            self::Confirmed => 'Confirmar agendamento',
            self::InProgress => 'Iniciar atendimento',
            self::Completed => 'Concluir atendimento',
            self::NoShow => 'Registrar ausência',
            default => null,
        };
    }

    /** @return list<string> */
    public static function occupyingValues(): array
    {
        return [self::Scheduled->value, self::Confirmed->value, self::InProgress->value, self::Completed->value];
    }
}
