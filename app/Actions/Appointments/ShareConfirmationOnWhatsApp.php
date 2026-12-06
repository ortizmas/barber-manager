<?php

namespace App\Actions\Appointments;

use App\Models\Appointment;
use App\Support\Tenancy\TenantContext;
use App\Support\WhatsApp\ClickToChat;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Gate;

class ShareConfirmationOnWhatsApp
{
    public function url(Appointment $appointment, mixed $link): ?string
    {
        $tenant = app(TenantContext::class)->get();

        if ($tenant === null || Gate::denies('update', $appointment) || ! is_string($link)) {
            return null;
        }

        $record = Appointment::query()->with('customer')->find($appointment->id);
        $token = basename($link);
        $now = CarbonImmutable::now('UTC');

        if ($record === null || ! $record->canConfirm($now) || ! $record->acceptsConfirmationToken($token, $now)) {
            return null;
        }

        $customer = $record->customer;
        if (! $customer?->is_active || $customer->whatsapp_consented_at === null
            || ($phone = ClickToChat::normalizePhone($customer->phone)) === null) {
            return null;
        }

        $confirmationUrl = route('appointment-confirmation.show', [
            'tenant' => $tenant,
            'appointment' => $record->id,
            'token' => $token,
        ]);
        $time = $record->starts_at->setTimezone($tenant->timezone)->format('d/m/Y \à\s H:i');

        $message = "Olá! Confirme seu agendamento em {$tenant->name} para {$time}.";

        if ($record->public_booking_confirmation_due_at !== null) {
            $deadline = $record->confirmation_expires_at->setTimezone($tenant->timezone)->format('d/m/Y H:i:s');
            $message .= " O link é válido até {$deadline} (horário da barbearia).";
        }

        return ClickToChat::url($phone, "{$message}\n{$confirmationUrl}");
    }
}
