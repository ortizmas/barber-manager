<?php

namespace App\Actions\ScheduleBlocks;

use App\Models\Branch;
use App\Models\Professional;
use App\Models\ScheduleBlock;
use App\Support\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use DateTimeZone;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

class SaveScheduleBlock
{
    public const LOCAL_DATETIME_FORMAT = 'Y-m-d\TH:i';

    public const REASON_MAX_LENGTH = 255;

    /** @param array<string, mixed> $data */
    public function handle(array $data, ?ScheduleBlock $block = null): ScheduleBlock
    {
        Gate::authorize($block === null ? 'create' : 'update', $block ?? ScheduleBlock::class);

        $attributes = Validator::make(['data' => $data], [
            'data.professional_id' => ['bail', 'required_without:data.branch_id', 'nullable', 'integer', 'min:1'],
            'data.branch_id' => ['bail', 'required_without:data.professional_id', 'nullable', 'integer', 'min:1'],
            'data.starts_at' => ['bail', 'required', 'date_format:'.self::LOCAL_DATETIME_FORMAT, 'not_regex:/^0000-/'],
            'data.ends_at' => ['bail', 'required', 'date_format:'.self::LOCAL_DATETIME_FORMAT, 'not_regex:/^0000-/'],
            'data.reason' => ['nullable', 'string', 'max:'.self::REASON_MAX_LENGTH, 'not_regex:/\x00/'],
            'data.is_active' => ['required', 'boolean'],
        ], [
            'required_without' => 'Selecione uma unidade, um profissional ou ambos.',
            'data.starts_at.not_regex' => 'Informe um ano válido para o início.',
            'data.ends_at.not_regex' => 'Informe um ano válido para o término.',
            'data.reason.not_regex' => 'O campo :attribute contém um caractere inválido.',
        ], [
            'data.professional_id' => 'profissional',
            'data.branch_id' => 'unidade',
            'data.starts_at' => 'início',
            'data.ends_at' => 'término',
            'data.reason' => 'motivo',
            'data.is_active' => 'situação',
        ])->validate()['data'] + ['branch_id' => null, 'professional_id' => null, 'reason' => null];

        if ($attributes['professional_id'] !== null && ! Professional::query()->whereKey($attributes['professional_id'])->exists()) {
            throw ValidationException::withMessages([
                'data.professional_id' => 'Selecione um profissional cadastrado nesta empresa.',
            ]);
        }

        if ($attributes['branch_id'] !== null) {
            $branch = Branch::withTrashed()->find($attributes['branch_id']);

            if ($branch === null || ($branch->trashed() && ($attributes['is_active'] || $block?->branch_id !== $branch->id))) {
                throw ValidationException::withMessages([
                    'data.branch_id' => 'Selecione uma unidade cadastrada e disponível nesta empresa.',
                ]);
            }
        }

        $timezone = new DateTimeZone(app(TenantContext::class)->get()->timezone);
        $attributes['starts_at'] = $this->toUtc($attributes['starts_at'], $timezone, 'data.starts_at');
        $attributes['ends_at'] = $this->toUtc($attributes['ends_at'], $timezone, 'data.ends_at');

        if ($attributes['ends_at']->lessThanOrEqualTo($attributes['starts_at'])) {
            throw ValidationException::withMessages([
                'data.ends_at' => 'O término deve ser posterior ao início do bloqueio.',
            ]);
        }

        $block ??= new ScheduleBlock;
        $block->fill($attributes)->save();

        return $block;
    }

    private function toUtc(string $value, DateTimeZone $timezone, string $field): CarbonImmutable
    {
        $date = CarbonImmutable::createFromFormat('!'.self::LOCAL_DATETIME_FORMAT, $value, $timezone);

        if ($date->format(self::LOCAL_DATETIME_FORMAT) !== $value) {
            throw ValidationException::withMessages([$field => 'Este horário local não existe no fuso da barbearia.']);
        }

        $timestamp = $date->getTimestamp();
        $transitions = $timezone->getTransitions($timestamp - 86400, $timestamp + 86400) ?: [];

        // Another offset can map the same wall time to a different instant when clocks move back.
        foreach ($transitions as $transition) {
            $offset = $transition['offset'];
            if ($offset !== $date->getOffset() && $date->setTimestamp($timestamp + $date->getOffset() - $offset)
                ->format(self::LOCAL_DATETIME_FORMAT) === $value) {
                throw ValidationException::withMessages([$field => 'Este horário local ocorre duas vezes no fuso da barbearia. Escolha outro horário.']);
            }
        }

        return $date->utc();
    }
}
