<?php

namespace App\Services\Operations;

use App\Models\Appointment;
use App\Models\CashSession;
use App\Support\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Query\JoinClause;
use Illuminate\Support\Facades\Gate;

class OperationalOverview
{
    /** @return array<string, int> */
    public function appointmentCounts(): array
    {
        Gate::authorize('viewAny', Appointment::class);
        $now = $this->localNow();

        return $this->appointmentsToday($now)->toBase()
            ->selectRaw('status, count(*) AS total')->groupBy('status')
            ->pluck('total', 'status')->map(fn ($count): int => (int) $count)->all();
    }

    /** @return Collection<int, Appointment> */
    public function upcomingAppointments(): Collection
    {
        Gate::authorize('viewAny', Appointment::class);
        $now = $this->localNow();

        return $this->appointmentsToday($now)->awaitingVisit()->withoutExpiredReservationsAt($now->utc())
            ->where('appointments.starts_at', '>=', $now->utc())
            ->leftJoin('branches', fn (JoinClause $join) => $join
                ->on('branches.tenant_id', 'appointments.tenant_id')->on('branches.id', 'appointments.branch_id'))
            ->leftJoin('customers', fn (JoinClause $join) => $join
                ->on('customers.tenant_id', 'appointments.tenant_id')->on('customers.id', 'appointments.customer_id'))
            ->leftJoin('professionals', fn (JoinClause $join) => $join
                ->on('professionals.tenant_id', 'appointments.tenant_id')->on('professionals.id', 'appointments.professional_id'))
            ->leftJoin('services', fn (JoinClause $join) => $join
                ->on('services.tenant_id', 'appointments.tenant_id')->on('services.id', 'appointments.service_id'))
            ->orderBy('appointments.starts_at')->orderBy('appointments.id')->limit(5)
            ->get([
                'appointments.id', 'appointments.starts_at', 'appointments.status',
                'branches.name as branch_name', 'customers.name as customer_name',
                'professionals.name as professional_name', 'services.name as service_name',
            ]);
    }

    public function openCashSessions(): int
    {
        Gate::authorize('viewAny', CashSession::class);

        return CashSession::query()->whereNull('closed_at')->count();
    }

    private function localNow(): CarbonImmutable
    {
        return CarbonImmutable::now(app(TenantContext::class)->get()->timezone);
    }

    private function appointmentsToday(CarbonImmutable $now): Builder
    {
        return Appointment::query()
            ->where('appointments.starts_at', '>=', $now->startOfDay()->utc())
            ->where('appointments.starts_at', '<', $now->addDay()->startOfDay()->utc());
    }
}
