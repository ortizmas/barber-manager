<?php

namespace App\Services\Appointments;

use App\Models\Appointment;
use App\Services\Availability\FindAvailableSlots;
use App\Support\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ReserveAppointmentSlot
{
    public function __construct(private FindAvailableSlots $availability) {}

    /** @return array{professional_id: int, starts_at: CarbonImmutable, ends_at: CarbonImmutable} */
    public function requireSlot(
        int $branchId,
        int $serviceId,
        int $professionalId,
        CarbonImmutable $startsAt,
        ?Appointment $rescheduling = null,
    ): array {
        $timezone = app(TenantContext::class)->get()->timezone;
        $slots = $this->availability->handle(
            $branchId,
            $serviceId,
            $startsAt->setTimezone($timezone)->toDateString(),
            $professionalId,
            $rescheduling,
        );
        $slot = collect($slots)->first(fn (array $slot): bool => $slot['starts_at']->equalTo($startsAt));

        return $slot ?? throw $this->unavailable();
    }

    /** @param Closure(): Appointment $write */
    public function transaction(Closure $write): Appointment
    {
        try {
            return DB::transaction($write);
        } catch (QueryException $exception) {
            if ($exception->getCode() === '23P01' && str_contains($exception->getMessage(), 'appointments_professional_no_overlap')) {
                throw $this->unavailable();
            }

            throw $exception;
        }
    }

    private function unavailable(): ValidationException
    {
        return ValidationException::withMessages(['starts_at' => 'Este horário não está mais disponível. Selecione outro horário.']);
    }
}
