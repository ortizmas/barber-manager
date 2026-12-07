<?php

namespace App\Jobs;

use App\Models\Appointment;
use App\Models\Tenant;
use App\Notifications\AppointmentReminder;
use App\Support\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;

class SendAppointmentReminder implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public array $backoff = [60, 300];

    public function __construct(
        public readonly int $tenantId,
        public readonly int $appointmentId,
        public readonly string $requestId,
    ) {}

    public function handle(TenantContext $context): void
    {
        $tenant = Tenant::query()->find($this->tenantId);

        if (! $tenant?->isActive()) {
            return;
        }

        $context->run($tenant, fn () => DB::transaction(function () use ($tenant): void {
            $record = Appointment::query()->awaitingVisit()
                ->where('reminder_request_id', $this->requestId)->whereNull('reminder_sent_at')
                ->lockForUpdate()->find($this->appointmentId);

            $now = CarbonImmutable::now('UTC');

            if ($record === null || $record->starts_at <= $now || $record->hasExpiredReservationAt($now)) {
                return;
            }

            $customer = $record->customer()->sharedLock()->first();

            if (! $customer?->is_active || $customer->reminder_email_consented_at === null
                || ! filter_var($customer->email, FILTER_VALIDATE_EMAIL)) {
                $record->forceFill(['reminder_request_id' => null])->saveOrFail();

                return;
            }

            Notification::route('mail', $customer->email)->notifyNow(new AppointmentReminder(
                $tenant->name,
                $record->starts_at->setTimezone($tenant->timezone)->format('d/m/Y \à\s H:i'),
                $record->branch?->name,
            ));
            $record->forceFill(['reminder_sent_at' => now('UTC')])->saveOrFail();
        }));
    }
}
