<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

enum PlanChangeTiming: string implements HasLabel
{
    case Immediate = 'immediate';
    case AtEnd = 'at_end';

    public function getLabel(): string
    {
        return match ($this) {
            self::Immediate => 'Hoje',
            self::AtEnd => 'No vencimento',
        };
    }
}
