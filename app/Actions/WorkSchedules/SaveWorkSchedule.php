<?php

namespace App\Actions\WorkSchedules;

use App\Enums\Weekday;
use App\Models\Branch;
use App\Models\Professional;
use App\Models\WorkSchedule;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

class SaveWorkSchedule
{
    /** @param array<string, mixed> $data */
    public function handle(array $data, ?WorkSchedule $schedule = null): WorkSchedule
    {
        Gate::authorize($schedule === null ? 'create' : 'update', $schedule ?? WorkSchedule::class);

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

        return DB::transaction(function () use ($schedule, $attributes): WorkSchedule {
            $schedule = $schedule === null
                ? new WorkSchedule
                : WorkSchedule::query()->lockForUpdate()->findOrFail($schedule->getKey());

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
                ->where('starts_at', '<', $attributes['ends_at'])
                ->where('ends_at', '>', $attributes['starts_at'])
                ->when($schedule->exists, fn ($query) => $query->whereKeyNot($schedule->getKey()))
                ->exists()) {
                throw ValidationException::withMessages([
                    'data.starts_at' => 'O profissional já tem um turno ativo que se sobrepõe a este horário.',
                ]);
            }

            $schedule->fill($attributes)->save();

            return $schedule;
        });
    }
}
