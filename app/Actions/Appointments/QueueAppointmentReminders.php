<?php

namespace App\Actions\Appointments;

use App\Enums\TenantStatus;
use App\Jobs\SendAppointmentReminder;
use App\Models\Appointment;
use App\Models\Tenant;
use App\Support\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use LogicException;

class QueueAppointmentReminders
{
    public function handle(TenantContext $context): int
    {
        if (DB::connection(config('queue.connections.database.connection')) !== DB::connection()) {
            throw new LogicException('Appointment reminders require the database queue on the application connection.');
        }

        $queued = 0;

        Tenant::query()->where('status', TenantStatus::Active)->eachById(function (Tenant $tenant) use ($context, &$queued): void {
            $context->run($tenant, function () use ($tenant, &$queued): void {
                $this->eligible()->select('id')->eachById(function (Appointment $candidate) use ($tenant, &$queued): void {
                    $queued += DB::transaction(function () use ($tenant, $candidate): int {
                        $record = $this->eligible()->lockForUpdate()->find($candidate->id);
                        if ($record === null) {
                            return 0;
                        }

                        $requestId = Str::uuid()->toString();
                        $record->forceFill(['reminder_request_id' => $requestId])->saveOrFail();
                        Bus::dispatch((new SendAppointmentReminder($tenant->id, $record->id, $requestId))
                            ->onConnection('database')->beforeCommit());

                        return 1;
                    });
                });
            });
        });

        return $queued;
    }

    private function eligible(): Builder
    {
        $now = CarbonImmutable::now('UTC');

        return Appointment::query()->awaitingVisit()->withoutExpiredReservationsAt($now)
            ->whereNull('reminder_request_id')
            ->where('starts_at', '>', $now)
            ->where('starts_at', '<=', $now->addHours(24))
            ->whereHas('customer', fn (Builder $query) => $query->where('is_active', true)
                ->whereNotNull('email')->whereNotNull('reminder_email_consented_at'));
    }
}
