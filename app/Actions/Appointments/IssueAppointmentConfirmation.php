<?php

namespace App\Actions\Appointments;

use App\Models\Appointment;
use App\Support\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use RuntimeException;

class IssueAppointmentConfirmation
{
    public function handle(Appointment $appointment): string
    {
        Gate::authorize('update', $appointment);

        return DB::transaction(function () use ($appointment): string {
            $record = Appointment::query()->lockForUpdate()->findOrFail($appointment->getKey());
            $now = CarbonImmutable::now('UTC');

            if (! $record->canConfirm($now)) {
                throw ValidationException::withMessages([
                    'status' => 'O link só pode ser gerado para uma reserva agendada dentro do prazo de confirmação.',
                ]);
            }

            $expiresAt = min($now->addHours(48), $record->starts_at);

            if ($record->public_booking_confirmation_due_at !== null) {
                $expiresAt = min($expiresAt, $record->public_booking_confirmation_due_at);
            }

            $token = Str::random(48);
            $record->forceFill([
                'confirmation_token_hash' => hash('sha256', $token),
                'confirmation_expires_at' => $expiresAt,
            ]);

            if (! $record->save()) {
                throw new RuntimeException('The appointment confirmation link could not be saved.');
            }

            return route('appointment-confirmation.show', [
                'tenant' => app(TenantContext::class)->get(),
                'appointment' => $record->id,
                'token' => $token,
            ]);
        });
    }
}
