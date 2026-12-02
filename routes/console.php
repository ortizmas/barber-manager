<?php

use App\Actions\Appointments\QueueAppointmentReminders;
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

Schedule::command('appointments:queue-reminders')->everyFiveMinutes()->withoutOverlapping(10);
