<?php

namespace App\Jobs;

use App\Filament\Company\Pages\AppointmentCalendar;
use App\Models\Appointment;
use App\Models\Tenant;
use App\Models\User;
use App\Notifications\AppointmentTeamEmail;
use App\Support\Tenancy\TenantContext;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Gate;

class SendAppointmentEmail implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public array $backoff = [60, 300];

    public function __construct(
        public readonly int $tenantId,
        public readonly int $userId,
        public readonly string $title,
        public readonly string $time,
    ) {}

    public function handle(TenantContext $context): void
    {
        $tenant = Tenant::query()->find($this->tenantId);

        if (! $tenant?->isActive()) {
            return;
        }

        $context->run($tenant, function () use ($tenant): void {
            $recipient = User::query()->where('tenant_id', $tenant->id)
                ->where('is_active', true)->where('appointment_email_opt_in', true)->find($this->userId);

            if ($recipient === null || Gate::forUser($recipient)->denies('viewAny', Appointment::class)) {
                return;
            }

            $recipient->notifyNow(new AppointmentTeamEmail(
                $this->title,
                $this->time,
                AppointmentCalendar::getUrl(panel: 'app', tenant: $tenant),
            ));
        });
    }
}
