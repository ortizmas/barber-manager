<?php

namespace App\Actions\Appointments;

use App\Models\Appointment;
use App\Models\Customer;
use App\Models\Service;
use App\Models\Tenant;
use App\Services\Appointments\ReserveAppointmentSlot;
use App\Support\Tenancy\TenantContext;
use App\Support\WhatsApp\ClickToChat;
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
        bool $whatsappConsent = false,
    ): Appointment {
        $context = app(TenantContext::class);
        $tenant = $context->get();

        if ($tenant === null) {
            throw new AuthorizationException;
        }

        Gate::authorize('bookPublicly', $tenant);

        return $this->reservation->transaction(function () use ($context, $tenant, $branchId, $professionalId, $serviceId, $startsAt, $name, $phone, $whatsappConsent): Appointment {
            $current = Tenant::query()->sharedLock()->findOrFail($tenant->id);
            Gate::authorize('bookPublicly', $current);

            return $context->run($current, function () use ($current, $branchId, $professionalId, $serviceId, $startsAt, $name, $phone, $whatsappConsent): Appointment {
                $service = Service::query()->where('is_active', true)->sharedLock()->find($serviceId);

                if ($service === null) {
                    throw ValidationException::withMessages(['service_id' => 'Selecione um serviço disponível.']);
                }

                $slot = $this->reservation->requirePublicSlot($branchId, $serviceId, $professionalId, $startsAt);
                $confirmationDueAt = $this->confirmationDueAt($current, $slot['starts_at']);
                $allowWhatsApp = $confirmationDueAt !== null && $whatsappConsent;

                if ($allowWhatsApp && ClickToChat::normalizePhone($phone) === null) {
                    throw ValidationException::withMessages(['phone' => 'Informe um telefone com DDD ou um número internacional com DDI e sinal de + para contato pelo WhatsApp.']);
                }

                $customer = new Customer(['name' => $name, 'phone' => $phone, 'is_active' => true]);
                $customer->whatsapp_consented_at = $allowWhatsApp ? now('UTC') : null;
                $customer->saveOrFail();

                $appointment = $this->reservation->create($branchId, $customer->id, $service, $slot, $confirmationDueAt);
                $this->notifications->handle($appointment, 'Novo agendamento pelo portal');

                return $appointment;
            });
        });
    }

    private function confirmationDueAt(Tenant $tenant, CarbonImmutable $startsAt): ?CarbonImmutable
    {
        if ($tenant->public_booking_confirmation_minutes === null) {
            return null;
        }

        $now = CarbonImmutable::now('UTC');
        $dueAt = min(
            $now->addMinutes($tenant->public_booking_confirmation_minutes),
            $startsAt->utc()->subMinute(),
        );

        if ($dueAt <= $now) {
            throw ValidationException::withMessages(['starts_at' => 'Selecione um horário com antecedência suficiente para confirmar a reserva.']);
        }

        return $dueAt;
    }
}
