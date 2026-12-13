<?php

use App\Actions\Appointments\ExpireAppointmentReservations;
use App\Actions\Appointments\QueueAppointmentReminders;
use App\Support\Monitoring\SchedulerHeartbeat;
use App\Support\Tenancy\TenantContext;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Artisan::command('appointments:queue-reminders', function (QueueAppointmentReminders $reminders, TenantContext $context): void {
    $this->info('Lembretes enfileirados: '.$reminders->handle($context));
})->purpose('Enfileirar lembretes de agendamentos das próximas 24 horas');

Artisan::command('appointments:expire-reservations', function (ExpireAppointmentReservations $reservations, TenantContext $context): void {
    $this->info('Reservas expiradas: '.$reservations->handle($context));
})->purpose('Registrar a expiração das reservas provisórias com prazo vencido');

Schedule::command('appointments:expire-reservations')->everyMinute()->withoutOverlapping(10);

Schedule::command('appointments:queue-reminders')->everyFiveMinutes()->withoutOverlapping(10);

// Platform heartbeat: the master panel warns when it is older than five minutes.
Schedule::call(fn (SchedulerHeartbeat $heartbeat) => $heartbeat->beat())
    ->name('scheduler:heartbeat')
    ->everyMinute();

Schedule::command('queue:prune-failed', ['--hours' => config('queue.failed.retention_hours')])
    ->daily()
    ->withoutOverlapping(10);
