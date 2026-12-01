<?php

namespace App\Actions\Club;

use App\Models\ClubPlan;
use App\Models\Service;
use App\Support\CatalogEntryDetails;
use App\Support\FinancialAmount;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class SaveClubPlan
{
    public function handle(array $data, ?ClubPlan $plan = null): ClubPlan
    {
        Gate::authorize($plan === null ? 'create' : 'update', $plan ?? ClubPlan::class);

        $data['price'] = FinancialAmount::normalize($data['price'] ?? null);
        $attributes = CatalogEntryDetails::validate($data, [
            'data.service_id' => ['required', 'integer', 'min:1'],
            'data.price' => FinancialAmount::RULES,
            'data.visit_limit' => ['required', 'integer', 'between:1,2147483647'],
        ], [
            'data.service_id' => 'serviço',
            'data.price' => 'mensalidade',
            'data.visit_limit' => 'atendimentos por ciclo',
        ]);

        $keepingInactiveService = $plan?->service_id === (int) $attributes['service_id'] && ! $attributes['is_active'];
        if (! $keepingInactiveService && ! Service::query()->whereKey($attributes['service_id'])->where('is_active', true)->exists()) {
            throw ValidationException::withMessages(['data.service_id' => 'Selecione um serviço ativo desta empresa.']);
        }

        $plan ??= new ClubPlan;
        try {
            $plan->fill($attributes)->saveOrFail();
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['data.name' => 'Já existe um plano com este nome.']);
        }

        return $plan;
    }
}
