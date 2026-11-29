<?php

namespace App\Actions\Appointments;

use App\Models\Appointment;
use App\Models\Customer;
use App\Models\Service;
use App\Services\Availability\FindAvailableSlots;
use App\Support\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class BookAppointment
{
    public function __construct(private FindAvailableSlots $availability) {}

    public function handle(
        int $branchId,
        int $customerId,
        int $professionalId,
        int $serviceId,
        CarbonImmutable $startsAt,
    ): Appointment {
        Gate::authorize('create', Appointment::class);

        $tenant = app(TenantContext::class)->get();

        try {
            return DB::transaction(function () use ($branchId, $customerId, $professionalId, $serviceId, $startsAt, $tenant): Appointment {
                if (! Customer::query()->whereKey($customerId)->where('is_active', true)->exists()) {
                    throw ValidationException::withMessages(['customer_id' => 'Selecione um cliente ativo desta empresa.']);
                }

                $service = Service::query()->where('is_active', true)->sharedLock()->find($serviceId);

                if ($service === null) {
                    throw ValidationException::withMessages(['service_id' => 'Selecione um serviço ativo desta empresa.']);
                }

                $slots = $this->availability->handle($branchId, $serviceId, $startsAt->setTimezone($tenant->timezone)->toDateString(), $professionalId);
                $slot = collect($slots)->first(fn (array $slot): bool => $slot['starts_at']->equalTo($startsAt));

                if ($slot === null) {
                    throw $this->unavailable();
                }

                return Appointment::query()->create([
                    'branch_id' => $branchId,
                    'customer_id' => $customerId,
                    'professional_id' => $professionalId,
                    'service_id' => $serviceId,
                    'starts_at' => $slot['starts_at'],
                    'ends_at' => $slot['ends_at'],
                    'price' => $service->price,
                    'currency' => $tenant->currency,
                ]);
            });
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
