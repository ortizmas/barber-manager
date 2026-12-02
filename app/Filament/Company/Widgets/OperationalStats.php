<?php

namespace App\Filament\Company\Widgets;

use App\Enums\AppointmentStatus;
use App\Filament\Company\Pages\AppointmentCalendar;
use App\Filament\Company\Resources\CashSessions\CashSessionResource;
use App\Models\Appointment;
use App\Models\CashSession;
use App\Services\Operations\OperationalOverview;
use Filament\Support\Icons\Heroicon;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Number;

class OperationalStats extends StatsOverviewWidget
{
    protected static ?bool $isLazyLoaded = false;

    protected static ?int $sort = -5;

    protected ?string $pollingInterval = null;

    protected ?string $heading = 'Operação de hoje';

    public static function canView(): bool
    {
        return Gate::allows('viewAny', Appointment::class) || Gate::allows('viewAny', CashSession::class);
    }

    protected function getColumns(): array
    {
        $cards = count($this->getCachedStats());

        return ['@sm' => min(2, $cards), '@xl' => $cards];
    }

    protected function getStats(): array
    {
        abort_unless(static::canView(), 403);

        $overview = app(OperationalOverview::class);
        $stats = [];

        if (Gate::allows('viewAny', Appointment::class)) {
            $counts = $overview->appointmentCounts();
            $stats = [
                Stat::make('Agendamentos de hoje', Number::format(array_sum($counts), locale: 'pt_BR'))
                    ->icon(Heroicon::OutlinedCalendarDays)
                    ->url(AppointmentCalendar::getUrl()),
                Stat::make('Concluídos hoje', Number::format($counts[AppointmentStatus::Completed->value] ?? 0, locale: 'pt_BR'))
                    ->icon(Heroicon::OutlinedCheckCircle)
                    ->color('success'),
                Stat::make('Cancelados e ausências', Number::format(
                    ($counts[AppointmentStatus::Canceled->value] ?? 0) + ($counts[AppointmentStatus::NoShow->value] ?? 0),
                    locale: 'pt_BR',
                ))
                    ->icon(Heroicon::OutlinedCalendarDays),
            ];
        }

        if (Gate::allows('viewAny', CashSession::class)) {
            $stats[] = Stat::make('Caixas abertos', Number::format($overview->openCashSessions(), locale: 'pt_BR'))
                ->icon(Heroicon::OutlinedBanknotes)
                ->url(CashSessionResource::getUrl());
        }

        return $stats;
    }
}
