<?php

namespace App\Actions\Appointments;

use App\Models\Appointment;
use App\Models\Customer;
use App\Models\Service;
use App\Models\Tenant;
use App\Services\Appointments\ReserveAppointmentSlot;
use App\Support\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class BookPublicAppointment
{
    public function __construct(private ReserveAppointmentSlot $reservation, private NotifyAppointmentTeam $notifications) {}

    public function handle(
        int $branchId,
        int $professionalId,
        int $serviceId,
        CarbonImmutable $startsAt,
        string $name,
        string $phone,
    ): Appointment {
        $context = app(TenantContext::class);
        $tenant = $context->get();

        if ($tenant === null) {
            throw new AuthorizationException;
        }

        Gate::authorize('bookPublicly', $tenant);

        return $this->reservation->transaction(function () use ($context, $tenant, $branchId, $professionalId, $serviceId, $startsAt, $name, $phone): Appointment {
            $current = Tenant::query()->sharedLock()->findOrFail($tenant->id);
            Gate::authorize('bookPublicly', $current);

            return $context->run($current, function () use ($branchId, $professionalId, $serviceId, $startsAt, $name, $phone): Appointment {
                $service = Service::query()->where('is_active', true)->sharedLock()->find($serviceId);

                if ($service === null) {
                    throw ValidationException::withMessages(['service_id' => 'Selecione um serviço disponível.']);
                }

                $slot = $this->reservation->requirePublicSlot($branchId, $serviceId, $professionalId, $startsAt);
                $customer = Customer::query()->create(['name' => $name, 'phone' => $phone, 'is_active' => true]);

                $appointment = $this->reservation->create($branchId, $customer->id, $service, $slot);
                $this->notifications->handle($appointment, 'Novo agendamento pelo portal');

                return $appointment;
            });
        });
    }
}
