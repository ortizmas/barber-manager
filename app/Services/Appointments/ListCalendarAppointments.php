<?php

namespace App\Services\Appointments;

use App\Enums\AppointmentStatus;
use App\Models\Appointment;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Pagination\Paginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Gate;

class ListCalendarAppointments
{
    public function handle(
        CarbonImmutable $from,
        CarbonImmutable $until,
        ?int $branchId = null,
        ?int $professionalId = null,
        ?AppointmentStatus $status = null,
    ): Paginator {
        Gate::authorize('viewAny', Appointment::class);

        return Appointment::query()
            ->where('starts_at', '<', $until->utc())
            ->where('ends_at', '>', $from->utc())
            ->when($branchId !== null, fn (Builder $query) => $query->where('branch_id', $branchId))
            ->when($professionalId !== null, fn (Builder $query) => $query->where('professional_id', $professionalId))
            ->when($status !== null, fn (Builder $query) => $query->where('status', $status->value))
            ->withExists(['payment', 'clubVisit'])
            ->with(['branch:id,name', 'customer:id,name', 'professional:id,name', 'service:id,name'])
            ->orderBy('starts_at')
            ->orderBy('id')
            ->simplePaginate(70);
    }
}
