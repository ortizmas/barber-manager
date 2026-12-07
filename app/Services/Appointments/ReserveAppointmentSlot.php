<?php

namespace App\Services\Appointments;

use App\Actions\Appointments\ExpireAppointmentReservations;
use App\Models\Appointment;
use App\Models\Service;
use App\Services\Availability\FindAvailableSlots;
use App\Support\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ReserveAppointmentSlot
{
    public function __construct(
        private FindAvailableSlots $availability,
        private ExpireAppointmentReservations $expiration,
    ) {}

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

        return $this->matchSlot($slots, $startsAt);
    }

    /** @return array{professional_id: int, starts_at: CarbonImmutable, ends_at: CarbonImmutable} */
    public function requirePublicSlot(int $branchId, int $serviceId, int $professionalId, CarbonImmutable $startsAt): array
    {
        $timezone = app(TenantContext::class)->get()->timezone;

        return $this->matchSlot($this->availability->forPublicBooking(
            $branchId,
            $serviceId,
            $startsAt->setTimezone($timezone)->toDateString(),
            $professionalId,
        ), $startsAt);
    }

    /** @param array{professional_id: int, starts_at: CarbonImmutable, ends_at: CarbonImmutable} $slot */
    public function create(int $branchId, int $customerId, Service $service, array $slot, ?CarbonImmutable $confirmationDueAt = null, ?string $publicContactKey = null): Appointment
    {
        return Appointment::query()->create([
            'branch_id' => $branchId,
            'customer_id' => $customerId,
            'professional_id' => $slot['professional_id'],
            'service_id' => $service->id,
            'starts_at' => $slot['starts_at'],
            'ends_at' => $slot['ends_at'],
            'public_booking_confirmation_due_at' => $confirmationDueAt,
            'public_booking_contact_key' => $publicContactKey,
            'price' => $service->price,
            'currency' => app(TenantContext::class)->get()->currency,
        ]);
    }

    private function matchSlot(array $slots, CarbonImmutable $startsAt): array
    {
        $slot = collect($slots)->first(fn (array $slot): bool => $slot['starts_at']->equalTo($startsAt));

        if ($slot === null) {
            throw $this->unavailable();
        }

        $this->expiration->forSlot($slot['professional_id'], $slot['starts_at'], $slot['ends_at']);

        return $slot;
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
