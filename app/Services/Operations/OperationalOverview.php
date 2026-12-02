<?php

namespace App\Services\Operations;

use App\Models\Appointment;
use App\Models\CashSession;
use App\Support\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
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

        return $this->appointmentsToday($now)->awaitingVisit()
            ->where('starts_at', '>=', $now->utc())
            ->with(['branch:id,name', 'customer:id,name', 'professional:id,name', 'service:id,name'])
            ->orderBy('starts_at')->orderBy('id')->limit(5)->get();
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
            ->where('starts_at', '>=', $now->startOfDay()->utc())
            ->where('starts_at', '<', $now->addDay()->startOfDay()->utc());
    }
}
