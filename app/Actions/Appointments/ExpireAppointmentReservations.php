<?php

namespace App\Actions\Appointments;

use App\Models\Appointment;
use App\Models\Tenant;
use App\Support\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

class ExpireAppointmentReservations
{
    public function __construct(private ChangeAppointmentStatus $statuses) {}

    public function handle(TenantContext $context): int
    {
        $count = 0;
        $now = CarbonImmutable::now('UTC');

        Tenant::query()->select('id')->eachById(function (Tenant $tenant) use ($context, $now, &$count): void {
            $count += $context->run($tenant, fn (): int => $this->expire(
                Appointment::query()->expiredReservationsAt($now),
            ));
        });

        return $count;
    }

    /** Called inside the reservation transaction, before writing the new slot. */
    public function forSlot(int $professionalId, CarbonImmutable $startsAt, CarbonImmutable $endsAt): void
    {
        $this->expire(Appointment::query()->expiredReservationsAt(CarbonImmutable::now('UTC'))
            ->where('professional_id', $professionalId)
            ->where('starts_at', '<', $endsAt)
            ->where('ends_at', '>', $startsAt));
    }

    /** @param Builder<Appointment> $candidates */
    private function expire(Builder $candidates): int
    {
        $count = 0;

        (clone $candidates)->select('id')->eachById(function (Appointment $candidate) use ($candidates, &$count): void {
            $count += (int) DB::transaction(function () use ($candidates, $candidate): bool {
                $record = (clone $candidates)->lockForUpdate()->find($candidate->id);

                return $record !== null && $this->statuses->expireLocked($record);
            });
        }, 100);

        return $count;
    }
}
