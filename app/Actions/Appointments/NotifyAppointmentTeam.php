<?php

namespace App\Actions\Appointments;

use App\Enums\Permission;
use App\Filament\Company\Pages\AppointmentCalendar;
use App\Jobs\SendAppointmentEmail;
use App\Models\Appointment;
use App\Models\User;
use App\Support\Tenancy\TenantContext;
use Filament\Actions\Action;
use Filament\Notifications\DatabaseNotification;
use Filament\Notifications\Notification;
use Illuminate\Support\Facades\Notification as Notifier;
use Spatie\Permission\Models\Permission as StoredPermission;

class NotifyAppointmentTeam
{
    public function handle(Appointment $appointment, string $title): void
    {
        $tenant = app(TenantContext::class)->get();

        abort_unless($tenant !== null && $tenant->id === $appointment->tenant_id, 403);

        $permission = StoredPermission::query()->where('name', Permission::AppointmentsView->value)
            ->where('guard_name', 'web')->first();

        if ($permission === null) {
            return;
        }

        $time = $appointment->starts_at->setTimezone($tenant->timezone)->format('d/m/Y \à\s H:i');
        $message = Notification::make()
            ->title($title)
            ->body($time)
            ->actions([
                Action::make('calendar')->label('Abrir agenda')
                    ->url(AppointmentCalendar::getUrl(panel: 'app', tenant: $tenant, isAbsolute: false))
                    ->markAsRead(),
            ])
            ->getDatabaseMessage();

        User::query()->where('tenant_id', $tenant->id)
            ->where('is_active', true)->permission($permission)->chunkById(100, function ($users) use ($tenant, $message, $title, $time): void {
                Notifier::sendNow($users, new DatabaseNotification($message + ['tenant_id' => (string) $tenant->id]));

                foreach ($users->where('appointment_email_opt_in', true) as $user) {
                    SendAppointmentEmail::dispatch($tenant->id, $user->id, $title, $time)->afterCommit();
                }
            });
    }
}
