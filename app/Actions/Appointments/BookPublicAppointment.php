<?php

namespace App\Actions\Appointments;

use App\Enums\AppointmentStatus;
use App\Models\Appointment;
use App\Models\Customer;
use App\Models\Service;
use App\Models\Tenant;
use App\Services\Appointments\ReserveAppointmentSlot;
use App\Support\Tenancy\TenantContext;
use App\Support\WhatsApp\ClickToChat;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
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

                $contactKey = $this->reserveContactQuota($current, $phone);
                $slot = $this->reservation->requirePublicSlot($branchId, $serviceId, $professionalId, $startsAt);
                $confirmationDueAt = $this->confirmationDueAt($current, $slot['starts_at']);
                $allowWhatsApp = $whatsappConsent;

                if ($allowWhatsApp && ClickToChat::normalizePhone($phone) === null) {
                    throw ValidationException::withMessages(['phone' => 'Informe um telefone com DDD ou um número internacional com DDI e sinal de + para contato pelo WhatsApp.']);
                }

                $customer = new Customer(['name' => $name, 'phone' => $phone, 'is_active' => true]);
                $customer->whatsapp_consented_at = $allowWhatsApp ? now('UTC') : null;
                $customer->saveOrFail();

                $appointment = $this->reservation->create($branchId, $customer->id, $service, $slot, $confirmationDueAt, $contactKey);
                $this->notifications->handle($appointment, 'Novo agendamento pelo portal');

                return $appointment;
            });
        });
    }

    private function reserveContactQuota(Tenant $tenant, string $phone): string
    {
        $contact = ClickToChat::normalizePhone($phone) ?? preg_replace('/\D/', '', $phone);
        $key = hash_hmac('sha256', $tenant->id.':'.$contact, config('app.key'));

        DB::selectOne('SELECT pg_advisory_xact_lock(hashtextextended(?, 0))', ['public-booking-contact:'.$key]);

        $pending = Appointment::query()
            ->where('public_booking_contact_key', $key)
            ->where('status', AppointmentStatus::Scheduled)
            ->where('public_booking_confirmation_due_at', '>', now('UTC'))
            ->count();

        if ($pending >= config('security.max_pending_bookings_per_contact')) {
            throw ValidationException::withMessages(['phone' => 'Este telefone já atingiu o limite de reservas pendentes. Confirme uma reserva existente ou fale com a barbearia.']);
        }

        return $key;
    }

    private function confirmationDueAt(Tenant $tenant, CarbonImmutable $startsAt): CarbonImmutable
    {
        $minutes = $tenant->public_booking_confirmation_minutes ?? config('security.public_booking_confirmation_minutes');
        $now = CarbonImmutable::now('UTC');
        $dueAt = min(
            $now->addMinutes($minutes),
            $startsAt->utc()->subMinute(),
        );

        if ($dueAt <= $now) {
            throw ValidationException::withMessages(['starts_at' => 'Selecione um horário com antecedência suficiente para confirmar a reserva.']);
        }

        return $dueAt;
    }
}
