<?php

namespace App\Filament\Shared;

use App\Filament\Company\Pages\AppointmentCalendar;
use App\Filament\Resources\Tenants\TenantResource;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Pages\Dashboard as BaseDashboard;
use Filament\Support\Icons\Heroicon;

class Dashboard extends BaseDashboard
{
    protected static ?string $navigationLabel = 'Visão geral';

    protected function getHeaderActions(): array
    {
        if (Filament::getCurrentPanel()?->getId() === 'admin') {
            return [
                Action::make('createCompany')
                    ->label('Criar empresa')
                    ->icon(Heroicon::OutlinedPlus)
                    ->visible(fn (): bool => TenantResource::canCreate())
                    ->url(fn (): string => TenantResource::getUrl('create')),
            ];
        }

        return [
            Action::make('createAppointment')
                ->label('Novo agendamento')
                ->icon(Heroicon::OutlinedPlus)
                ->visible(fn (): bool => AppointmentCalendar::canBook())
                ->url(fn (): string => AppointmentCalendar::getUrl(['action' => 'book'])),
        ];
    }

    public function getTitle(): string
    {
        return Filament::getCurrentPanel()?->getId() === 'admin'
            ? 'Visão geral da plataforma'
            : 'Visão geral da barbearia';
    }
}
