<?php

namespace App\Actions\Appointments;

use App\Enums\AppointmentStatus;
use App\Models\Appointment;
use App\Models\Tenant;
use App\Services\Support\CompanySupport;
use App\Support\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use RuntimeException;

class ChangeAppointmentStatus
{
    public function __construct(private NotifyAppointmentTeam $notifications) {}

    public function handle(Appointment $appointment, AppointmentStatus $target): Appointment
    {
        return $this->transition($appointment, $target);
    }

    public function cancel(Appointment $appointment, string $reason): Appointment
    {
        return $this->transition($appointment, AppointmentStatus::Canceled, $reason);
    }

    public function confirmWithToken(int $appointmentId, string $token): Appointment
    {
        $tenant = app(TenantContext::class)->get();
        abort_unless($tenant?->isActive(), 404);

        return DB::transaction(function () use ($appointmentId, $token, $tenant): Appointment {
            abort_unless(Tenant::query()->sharedLock()->find($tenant->id)?->isActive(), 404);

            $record = Appointment::query()->lockForUpdate()->findOrFail($appointmentId);
            $now = CarbonImmutable::now('UTC');

            abort_unless($record->acceptsConfirmationToken($token, $now), 404);

            if ($record->status === AppointmentStatus::Confirmed) {
                return $record;
            }

            $this->saveTransition($record, AppointmentStatus::Confirmed, $now, null);
            $this->notifications->handle($record, 'Agendamento confirmado pelo cliente');

            return $record;
        });
    }

    /** The caller must hold the reservation row lock in its tenant context. */
    public function expireLocked(Appointment $record): bool
    {
        $now = CarbonImmutable::now('UTC');

        if (! $record->hasExpiredReservationAt($now)) {
            return false;
        }

        $record->forceFill([
            'confirmation_token_hash' => null,
            'confirmation_expires_at' => null,
            'reminder_request_id' => null,
        ]);
        $this->saveTransition($record, AppointmentStatus::Expired, $now, null, 'Prazo de confirmação encerrado.');

        return true;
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

            $allowed = match (true) {
                $reason !== null => $record->canChangeReservation($now),
                $target === AppointmentStatus::Confirmed => $record->canConfirm($now),
                default => $record->canChangeAttendanceStatus($target, $now),
            };

            if (! $allowed) {
                throw ValidationException::withMessages([
                    'status' => match (true) {
                        $reason !== null => 'Somente agendamentos agendados ou confirmados podem ser cancelados.',
                        $target === AppointmentStatus::Confirmed => 'Somente reservas agendadas podem ser confirmadas antes do início.',
                        default => 'Esta ação não está disponível para o estado e o horário atuais do agendamento.',
                    },
                ]);
            }

            return $this->saveTransition($record, $target, $now, Auth::id(), $reason);
        });
    }

    private function saveTransition(
        Appointment $record,
        AppointmentStatus $target,
        CarbonImmutable $now,
        ?int $actorId,
        ?string $reason = null,
    ): Appointment {
        $previous = $record->status;
        $record->status = $target;

        if (! $record->save()) {
            throw new RuntimeException('The appointment status could not be saved.');
        }

        $change = $record->statusChanges()->create([
            'branch_id' => $record->branch_id,
            'actor_id' => $actorId,
            'support_session_id' => app(CompanySupport::class)->auditSessionId($record->tenant_id, $actorId),
            'previous_status' => $previous,
            'new_status' => $target,
            'occurred_at' => $now,
            'reason' => $reason,
        ]);

        if (! $change->exists) {
            throw new RuntimeException('The appointment status history could not be saved.');
        }

        return $record;
    }
}
