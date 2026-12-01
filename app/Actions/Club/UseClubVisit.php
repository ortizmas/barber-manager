<?php

namespace App\Actions\Club;

use App\Enums\AppointmentStatus;
use App\Enums\PlanFeature;
use App\Models\Appointment;
use App\Models\ClubCycle;
use App\Models\ClubVisit;
use App\Services\Subscriptions\PlanAccess;
use App\Support\Tenancy\TenantContext;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class UseClubVisit
{
    public function handle(Appointment $appointment): ClubVisit
    {
        Gate::authorize('pay', $appointment);
        abort_unless(app(PlanAccess::class)->allows(PlanFeature::Loyalty), 403);

        return DB::transaction(function () use ($appointment): ClubVisit {
            $record = Appointment::query()->lockForUpdate()->findOrFail($appointment->id);
            $existing = $record->clubVisit()->first();
            if ($existing !== null) {
                return $existing;
            }

            if ($record->status !== AppointmentStatus::Completed || $record->payment()->exists()) {
                throw ValidationException::withMessages(['club' => 'O atendimento precisa estar concluído e sem pagamento registrado.']);
            }

            $date = $record->starts_at->setTimezone(app(TenantContext::class)->get()->timezone)->toDateString();
            $cycle = ClubCycle::query()->where('customer_id', $record->customer_id)->where('service_id', $record->service_id)
                ->where('starts_on', '<=', $date)->where('expires_on', '>', $date)->lockForUpdate()->first();

            if ($cycle === null || $cycle->visits()->count() >= $cycle->visit_limit) {
                throw ValidationException::withMessages(['club' => 'Nenhum atendimento do clube disponível para este serviço e data.']);
            }

            return $record->clubVisit()->create(['club_cycle_id' => $cycle->id, 'created_by' => Auth::id()]);
        }, attempts: 3);
    }
}
