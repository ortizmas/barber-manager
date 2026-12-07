<?php

namespace App\Services\Availability;

use App\Models\Appointment;
use App\Models\Branch;
use App\Models\ScheduleBlock;
use App\Models\Service;
use App\Models\Tenant;
use App\Models\WorkSchedule;
use App\Support\LocalDateTime;
use App\Support\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use DateTimeZone;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;

class FindAvailableSlots
{
    private const SLOT_INTERVAL_MINUTES = 15;

    /** @return list<array{professional_id: int, starts_at: CarbonImmutable, ends_at: CarbonImmutable}> */
    public function handle(
        int $branchId,
        int $serviceId,
        string $date,
        ?int $professionalId = null,
        ?Appointment $rescheduling = null,
    ): array {
        Gate::authorize('viewAny', WorkSchedule::class);

        if ($rescheduling !== null) {
            Gate::authorize('update', $rescheduling);

            if ($rescheduling->service_id !== $serviceId || ! $rescheduling->canChangeReservation()) {
                return [];
            }
        }

        return $this->find($branchId, $serviceId, $date, $professionalId, $rescheduling);
    }

    /** @return list<array{professional_id: int, starts_at: CarbonImmutable, ends_at: CarbonImmutable}> */
    public function forPublicBooking(int $branchId, int $serviceId, string $date, int $professionalId): array
    {
        $tenant = app(TenantContext::class)->get();

        if (! $tenant instanceof Tenant) {
            throw new AuthorizationException;
        }

        Gate::authorize('bookPublicly', $tenant);

        return $this->find($branchId, $serviceId, $date, $professionalId);
    }

    /** @return list<array{professional_id: int, starts_at: CarbonImmutable, ends_at: CarbonImmutable}> */
    private function find(int $branchId, int $serviceId, string $date, ?int $professionalId, ?Appointment $rescheduling = null): array
    {
        Validator::make(['date' => $date], [
            'date' => ['required', 'date_format:Y-m-d', 'not_regex:/^0000-/'],
        ], [], ['date' => 'data'])->validate();

        $timezone = new DateTimeZone(app(TenantContext::class)->get()->timezone);
        $day = CarbonImmutable::createFromFormat('!Y-m-d', $date, $timezone)->startOfDay();
        $dayEnd = $day->addDay()->startOfDay()->utc();
        $now = CarbonImmutable::now('UTC');

        if ($day->toDateString() !== $date || $dayEnd <= $now
            || ! Branch::query()->whereKey($branchId)->where('is_active', true)->exists()) {
            return [];
        }

        $service = Service::query()->where('is_active', true)->find($serviceId);

        if ($service === null) {
            return [];
        }

        $durationSeconds = $rescheduling === null
            ? $service->duration_minutes * 60
            : $rescheduling->ends_at->getTimestamp() - $rescheduling->starts_at->getTimestamp();

        $shifts = WorkSchedule::query()
            ->where('branch_id', $branchId)
            ->where('weekday', $day->isoWeekday())
            ->where(fn (Builder $query) => $query->whereNull('work_date')->orWhere('work_date', $day->toDateString()))
            ->where('work_schedules.is_active', true)
            ->when($professionalId !== null, fn (Builder $query) => $query->where('professional_id', $professionalId))
            ->whereHas('professional', fn (Builder $query) => $query
                ->where('professionals.is_active', true)
                ->whereHas('services', fn (Builder $query) => $query->whereKey($serviceId)->where('services.is_active', true)))
            ->orderBy('starts_at')
            ->get(['id', 'professional_id', 'starts_at', 'ends_at'])
            ->groupBy('professional_id');

        if ($shifts->isEmpty()) {
            return [];
        }

        $blocks = ScheduleBlock::query()
            ->where('is_active', true)
            ->where('starts_at', '<', $dayEnd)
            ->where('ends_at', '>', $day->utc())
            ->where(fn (Builder $query) => $query->whereNull('branch_id')->orWhere('branch_id', $branchId))
            ->where(fn (Builder $query) => $query->whereNull('professional_id')->orWhereIn('professional_id', $shifts->keys()))
            ->get(['professional_id', 'starts_at', 'ends_at'])
            ->groupBy(fn (ScheduleBlock $block): int => $block->professional_id ?? 0);

        $appointments = Appointment::query()->occupying()->withoutExpiredReservationsAt($now)
            ->when($rescheduling !== null, fn (Builder $query) => $query->whereKeyNot($rescheduling->getKey()))
            ->whereIn('professional_id', $shifts->keys())
            ->where('starts_at', '<', $dayEnd)
            ->where('ends_at', '>', $day->utc())
            ->get(['professional_id', 'starts_at', 'ends_at'])
            ->groupBy('professional_id');

        $slots = [];

        foreach ($shifts as $id => $professionalShifts) {
            $occupied = collect($blocks->get(0, []))
                ->concat($blocks->get($id, []))
                ->concat($appointments->get($id, []));

            $unavailable = $this->mergeIntervals($occupied->map(fn (ScheduleBlock|Appointment $record): array => [
                $record->starts_at,
                $record->ends_at,
            ])->all());
            $blockIndex = 0;

            foreach ($this->shiftIntervals($professionalShifts, $date, $timezone) as [$shiftStart, $shiftEnd]) {
                for ($start = $shiftStart; ($end = $start->addSeconds($durationSeconds)) <= $shiftEnd; $start = $start->addMinutes(self::SLOT_INTERVAL_MINUTES)) {
                    if ($start < $now) {
                        continue;
                    }

                    while (isset($unavailable[$blockIndex]) && $unavailable[$blockIndex][1] <= $start) {
                        $blockIndex++;
                    }

                    if (isset($unavailable[$blockIndex]) && $unavailable[$blockIndex][0] < $end) {
                        continue;
                    }

                    $slots[] = ['professional_id' => $id, 'starts_at' => $start, 'ends_at' => $end];
                }
            }
        }

        usort($slots, fn (array $left, array $right): int => [$left['starts_at'], $left['professional_id']]
            <=> [$right['starts_at'], $right['professional_id']]);

        return $slots;
    }

    /**
     * @param  Collection<int, WorkSchedule>  $shifts
     * @return list<array{CarbonImmutable, CarbonImmutable}>
     */
    private function shiftIntervals(Collection $shifts, string $date, DateTimeZone $timezone): array
    {
        $intervals = [];

        foreach ($shifts as $shift) {
            $starts = LocalDateTime::instants($date.'T'.substr($shift->starts_at, 0, 5), $timezone);
            $ends = LocalDateTime::instants($date.'T'.substr($shift->ends_at, 0, 5), $timezone);

            if (count($starts) === 1 && count($ends) === 1 && $starts[0] < $ends[0]) {
                $intervals[] = [$starts[0], $ends[0]];
            }
        }

        return $this->mergeIntervals($intervals);
    }

    /**
     * @param  list<array{CarbonImmutable, CarbonImmutable}>  $intervals
     * @return list<array{CarbonImmutable, CarbonImmutable}>
     */
    private function mergeIntervals(array $intervals): array
    {
        usort($intervals, fn (array $left, array $right): int => $left[0] <=> $right[0]);
        $merged = [];

        foreach ($intervals as [$start, $end]) {
            $last = array_key_last($merged);

            if ($last !== null && $start <= $merged[$last][1]) {
                $merged[$last][1] = max($merged[$last][1], $end);
            } else {
                $merged[] = [$start, $end];
            }
        }

        return $merged;
    }
}
