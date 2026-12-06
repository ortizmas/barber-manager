<?php

namespace App\Actions\Appointments;

use App\Enums\AppointmentStatus;
use App\Models\Appointment;
use App\Services\Appointments\ReserveAppointmentSlot;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use RuntimeException;

class RescheduleAppointment
{
    public function __construct(private ReserveAppointmentSlot $reservation) {}

    public function handle(Appointment $appointment, int $branchId, int $professionalId, CarbonImmutable $startsAt): Appointment
    {
        Gate::authorize('update', $appointment);

        return $this->reservation->transaction(function () use ($appointment, $branchId, $professionalId, $startsAt): Appointment {
            $record = Appointment::query()->lockForUpdate()->findOrFail($appointment->getKey());

            if (! $record->canChangeReservation()) {
                throw ValidationException::withMessages(['status' => 'Somente agendamentos agendados ou confirmados podem ser reagendados.']);
            }

            if ($record->matchesReservationSlot($branchId, $professionalId, $startsAt)) {
                throw ValidationException::withMessages(['starts_at' => 'Selecione um horário, profissional ou unidade diferente.']);
            }

            $slot = $this->reservation->requireSlot($branchId, $record->service_id, $professionalId, $startsAt, $record);

            $history = $record->reschedules()->make([
                'actor_id' => Auth::id(),
                'previous_branch_id' => $record->branch_id,
                'branch_id' => $branchId,
                'previous_professional_id' => $record->professional_id,
                'professional_id' => $professionalId,
                'previous_starts_at' => $record->starts_at,
                'previous_ends_at' => $record->ends_at,
                'starts_at' => $slot['starts_at'],
                'ends_at' => $slot['ends_at'],
                'previous_status' => $record->status,
                'new_status' => AppointmentStatus::Scheduled,
                'occurred_at' => CarbonImmutable::now('UTC'),
            ]);

            $confirmationDueAt = $record->status === AppointmentStatus::Scheduled
                ? $record->public_booking_confirmation_due_at?->min($slot['starts_at']->utc()->subMinute())
                : null;

            $record->fill([
                'branch_id' => $branchId,
                'professional_id' => $professionalId,
                'starts_at' => $slot['starts_at'],
                'ends_at' => $slot['ends_at'],
                'status' => AppointmentStatus::Scheduled,
            ]);

            $record->forceFill([
                'public_booking_confirmation_due_at' => $confirmationDueAt,
                'confirmation_token_hash' => null,
                'confirmation_expires_at' => null,
                'reminder_request_id' => null,
                'reminder_sent_at' => null,
            ]);

            if (! $record->save() || ! $history->save()) {
                throw new RuntimeException('The appointment reschedule could not be saved.');
            }

            return $record;
        });
    }
}
