<?php

namespace App\Actions\WorkSchedules;

use App\Enums\Weekday;
use App\Models\Branch;
use App\Models\Professional;
use App\Models\WorkSchedule;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class SaveWorkSchedule
{
    public function createBatch(array $data): WorkSchedule
    {
        Gate::authorize('create', WorkSchedule::class);

        if (is_array($data['weekdays'] ?? null)) {
            $data['weekdays'] = array_map(static fn (mixed $day): mixed => $day instanceof Weekday ? $day->value : $day, $data['weekdays']);
        }

        $selection = Validator::make(['data' => $data], [
            'data.period' => ['required', Rule::in(['recurring', 'week', 'month'])],
            'data.reference_date' => ['exclude_if:data.period,recurring', 'required', 'date_format:Y-m-d', 'not_regex:/^0000-/'],
            'data.weekdays' => ['required', 'array', 'list', 'min:1', 'max:7'],
            'data.weekdays.*' => ['bail', 'required', 'integer', 'between:1,7', 'distinct'],
        ])->validate()['data'];

        $days = array_map('intval', $selection['weekdays']);
        $dates = [];
        if ($selection['period'] === 'recurring') {
            foreach ($days as $day) {
                $dates[] = [$day, null];
            }
        } else {
            $reference = CarbonImmutable::parse($selection['reference_date'], 'UTC');
            $isWeek = $selection['period'] === 'week';
            $start = $isWeek ? $reference->startOfWeek(CarbonImmutable::MONDAY) : $reference->startOfMonth();
            $end = $isWeek ? $start->addDays(7) : $start->addMonth();

            for ($date = $start; $date < $end; $date = $date->addDay()) {
                if (in_array($date->isoWeekday(), $days, true)) {
                    $dates[] = [$date->isoWeekday(), $date->toDateString()];
                }
            }
        }

        return DB::transaction(function () use ($data, $dates): WorkSchedule {
            $first = null;
            foreach ($dates as [$weekday, $date]) {
                $record = $this->save(array_replace($data, ['weekday' => $weekday]), null, $date);
                $first ??= $record;
            }

            return $first;
        });
    }

    /** @param array<string, mixed> $data */
    public function handle(array $data, ?WorkSchedule $schedule = null): WorkSchedule
    {
        Gate::authorize($schedule === null ? 'create' : 'update', $schedule ?? WorkSchedule::class);

        if ($schedule?->work_date !== null) {
            $data['weekday'] = $schedule->weekday;
        }

        return $this->save($data, $schedule, null);
    }

    private function save(array $data, ?WorkSchedule $schedule, ?string $date): WorkSchedule
    {
        if (($data['weekday'] ?? null) instanceof Weekday) {
            $data['weekday'] = $data['weekday']->value;
        }

        $attributes = Validator::make(['data' => $data], [
            'data.professional_id' => ['required', 'integer', 'min:1'],
            'data.branch_id' => ['required', 'integer', 'min:1'],
            'data.weekday' => ['bail', 'required', 'integer', 'between:1,7'],
            'data.starts_at' => ['bail', 'required', 'date_format:H:i'],
            'data.ends_at' => ['bail', 'required', 'date_format:H:i', 'after:data.starts_at'],
            'data.is_active' => ['required', 'boolean'],
        ], [
            'data.ends_at.after' => 'O horário de término deve ser posterior ao início no mesmo dia.',
        ], [
            'data.professional_id' => 'profissional',
            'data.branch_id' => 'unidade',
            'data.weekday' => 'dia da semana',
            'data.starts_at' => 'início',
            'data.ends_at' => 'término',
            'data.is_active' => 'situação',
        ])->validate()['data'];

        return DB::transaction(function () use ($schedule, $attributes, $date): WorkSchedule {
            $schedule = $schedule === null
                ? new WorkSchedule
                : WorkSchedule::query()->lockForUpdate()->findOrFail($schedule->getKey());

            $date = $schedule->work_date?->toDateString() ?? $date;
            if ($date !== null) {
                $attributes['weekday'] = CarbonImmutable::parse($date, 'UTC')->isoWeekday();
            }

            $branch = Branch::withTrashed()->find($attributes['branch_id']);

            if ($branch === null || ($branch->trashed() && ($attributes['is_active'] || $schedule->branch_id !== $branch->id))) {
                throw ValidationException::withMessages([
                    'data.branch_id' => 'Selecione uma unidade cadastrada e disponível nesta empresa.',
                ]);
            }

            // Serialize the overlap check and write for this professional.
            $professional = Professional::query()->lockForUpdate()->find($attributes['professional_id']);

            if ($professional === null) {
                throw ValidationException::withMessages([
                    'data.professional_id' => 'Selecione um profissional cadastrado nesta empresa.',
                ]);
            }

            if ($attributes['is_active'] && WorkSchedule::query()
                ->where('professional_id', $professional->id)
                ->where('weekday', $attributes['weekday'])
                ->where('is_active', true)
                ->when($date !== null, fn ($query) => $query->where(fn ($query) => $query
                    ->whereNull('work_date')->orWhere('work_date', $date)))
                ->where('starts_at', '<', $attributes['ends_at'])
                ->where('ends_at', '>', $attributes['starts_at'])
                ->when($schedule->exists, fn ($query) => $query->whereKeyNot($schedule->getKey()))
                ->exists()) {
                throw ValidationException::withMessages([
                    'data.starts_at' => 'O profissional já tem um turno ativo que se sobrepõe a este horário.',
                ]);
            }

            $schedule->fill($attributes)->forceFill(['work_date' => $date])->saveOrFail();

            return $schedule;
        });
    }
}
