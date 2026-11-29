<?php

namespace App\Actions\Appointments;

use App\Enums\AppointmentStatus;
use App\Models\Appointment;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use RuntimeException;

class ChangeAppointmentStatus
{
    public function handle(Appointment $appointment, AppointmentStatus $target): Appointment
    {
        Gate::authorize('update', $appointment);

        return DB::transaction(function () use ($appointment, $target): Appointment {
            $record = Appointment::query()->lockForUpdate()->findOrFail($appointment->getKey());
            $now = CarbonImmutable::now('UTC');

            if (! $record->canChangeAttendanceStatus($target, $now)) {
                throw ValidationException::withMessages([
                    'status' => 'Esta ação não está disponível para o estado e o horário atuais do agendamento.',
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
            ]);

            if (! $change->exists) {
                throw new RuntimeException('The appointment status history could not be saved.');
            }

            return $record;
        });
    }
}
