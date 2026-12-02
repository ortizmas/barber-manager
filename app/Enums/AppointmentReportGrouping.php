<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

enum AppointmentReportGrouping: string implements HasLabel
{
    case Professional = 'professional';
    case Service = 'service';

    public function getLabel(): string
    {
        return match ($this) {
            self::Professional => 'Profissional',
            self::Service => 'Serviço',
        };
    }
}
