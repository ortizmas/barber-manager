<?php

namespace App\Filament\Shared;

use Filament\Facades\Filament;
use Filament\Pages\Dashboard as BaseDashboard;

class Dashboard extends BaseDashboard
{
    protected static ?string $navigationLabel = 'Visão geral';

    public function getTitle(): string
    {
        return Filament::getCurrentPanel()?->getId() === 'admin'
            ? 'Visão geral da plataforma'
            : 'Visão geral da barbearia';
    }
}
