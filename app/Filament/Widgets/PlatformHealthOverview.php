<?php

namespace App\Filament\Widgets;

use App\Models\User;
use App\Support\Monitoring\SchedulerHeartbeat;
use Filament\Support\Icons\Heroicon;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;
use Illuminate\Support\Facades\DB;

/**
 * Scheduler heartbeat and failed queue jobs, shown only to the master.
 *
 * Failed jobs are only counted: their payload may hold personal data and is
 * never read here.
 */
class PlatformHealthOverview extends StatsOverviewWidget
{
    protected static ?int $sort = -9;

    protected static ?bool $isLazyLoaded = false;

    protected ?string $heading = 'Saúde da plataforma';

    protected int|array|null $columns = 2;

    protected ?string $pollingInterval = '60s';

    public static function canView(): bool
    {
        $user = auth()->user();

        return $user instanceof User && $user->isMaster();
    }

    protected function getStats(): array
    {
        $heartbeat = app(SchedulerHeartbeat::class);
        $lastBeat = $heartbeat->lastBeatAt();

        $failedJobs = DB::table(config('queue.failed.table', 'failed_jobs'))->count();

        $scheduler = $heartbeat->isStale()
            ? Stat::make('Agendador (Cron)', 'Parado')
                ->description($lastBeat === null
                    ? 'Nenhuma execução registrada'
                    : 'Última execução '.$lastBeat->diffForHumans())
                ->descriptionIcon(Heroicon::OutlinedExclamationTriangle)
                ->color('danger')
            : Stat::make('Agendador (Cron)', 'Funcionando')
                ->description('Última execução '.$lastBeat->diffForHumans())
                ->descriptionIcon(Heroicon::OutlinedCheckCircle)
                ->color('success');

        return [
            $scheduler->icon(Heroicon::OutlinedClock),
            Stat::make('Jobs com falha', $failedJobs)
                ->description($failedJobs > 0 ? 'Verificar com queue:failed' : 'Nenhuma falha registrada')
                ->descriptionIcon($failedJobs > 0 ? Heroicon::OutlinedExclamationTriangle : Heroicon::OutlinedCheckCircle)
                ->color($failedJobs > 0 ? 'danger' : 'success')
                ->icon(Heroicon::OutlinedQueueList),
        ];
    }
}
