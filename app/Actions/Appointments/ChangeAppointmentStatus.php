<?php

namespace App\Actions\Appointments;

use App\Enums\AppointmentStatus;
use App\Models\Appointment;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use RuntimeException;

class ChangeAppointmentStatus
{
    public function handle(Appointment $appointment, AppointmentStatus $target): Appointment
    {
        return $this->transition($appointment, $target);
    }

    public function cancel(Appointment $appointment, string $reason): Appointment
    {
        return $this->transition($appointment, AppointmentStatus::Canceled, $reason);
    }

    private function transition(Appointment $appointment, AppointmentStatus $target, ?string $reason = null): Appointment
    {
        Gate::authorize('update', $appointment);

        if ($reason !== null) {
            $reason = Validator::make(['reason' => trim($reason)], [
                'reason' => ['required', 'string', 'max:255', 'not_regex:/\x00/'],
            ], [], ['reason' => 'motivo'])->validate()['reason'];
        }

        return DB::transaction(function () use ($appointment, $target, $reason): Appointment {
            $record = Appointment::query()->lockForUpdate()->findOrFail($appointment->getKey());
            $now = CarbonImmutable::now('UTC');

            $allowed = $reason === null
                ? $record->canChangeAttendanceStatus($target, $now)
                : $record->canChangeReservation();

            if (! $allowed) {
                throw ValidationException::withMessages([
                    'status' => $reason === null
                        ? 'Esta ação não está disponível para o estado e o horário atuais do agendamento.'
                        : 'Somente agendamentos agendados ou confirmados podem ser cancelados.',
                ]);
            }

            $previous = $record->status;
            $record->status = $target;

            if (! $record->save()) {
                throw new RuntimeException('The appointment status could not be saved.');
            }

            $change = $record->statusChanges()->create([
                'branch_id' => $record->branch_id,
                'actor_id' => Auth::id(),
                'previous_status' => $previous,
                'new_status' => $target,
                'occurred_at' => $now,
                'reason' => $reason,
            ]);

            if (! $change->exists) {
                throw new RuntimeException('The appointment status history could not be saved.');
            }

            return $record;
        });
    }
}
