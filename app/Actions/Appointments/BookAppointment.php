<?php

namespace App\Actions\Appointments;

use App\Models\Appointment;
use App\Models\Customer;
use App\Models\Service;
use App\Services\Appointments\ReserveAppointmentSlot;
use App\Support\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class BookAppointment
{
    public function __construct(private ReserveAppointmentSlot $reservation) {}

    public function handle(
        int $branchId,
        int $customerId,
        int $professionalId,
        int $serviceId,
        CarbonImmutable $startsAt,
    ): Appointment {
        Gate::authorize('create', Appointment::class);

        return $this->reservation->transaction(function () use ($branchId, $customerId, $professionalId, $serviceId, $startsAt): Appointment {
            if (! Customer::query()->whereKey($customerId)->where('is_active', true)->exists()) {
                throw ValidationException::withMessages(['customer_id' => 'Selecione um cliente ativo desta empresa.']);
            }

            $service = Service::query()->where('is_active', true)->sharedLock()->find($serviceId);

            if ($service === null) {
                throw ValidationException::withMessages(['service_id' => 'Selecione um serviço ativo desta empresa.']);
            }

            $slot = $this->reservation->requireSlot($branchId, $serviceId, $professionalId, $startsAt);

            return Appointment::query()->create([
                'branch_id' => $branchId,
                'customer_id' => $customerId,
                'professional_id' => $professionalId,
                'service_id' => $serviceId,
                'starts_at' => $slot['starts_at'],
                'ends_at' => $slot['ends_at'],
                'price' => $service->price,
                'currency' => app(TenantContext::class)->get()->currency,
            ]);
        });
    }
}
