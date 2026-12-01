<?php

namespace App\Actions\Plans;

use App\Enums\PlanBillingInterval;
use App\Enums\PlanFeature;
use App\Enums\PlanLimit;
use App\Models\Plan;
use App\Support\CatalogEntryDetails;
use App\Support\FinancialAmount;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class SavePlan
{
    public const CODE_LENGTH = 64;

    public function handle(array $data, ?Plan $plan = null): Plan
    {
        Gate::authorize($plan === null ? 'create' : 'update', $plan ?? Plan::class);

        $data['price'] = FinancialAmount::normalize($data['price'] ?? null);
        if (is_array($data['disabled_features'] ?? null)) {
            $data['disabled_features'] = array_map(
                fn ($feature) => $feature instanceof PlanFeature ? $feature->value : $feature,
                $data['disabled_features'],
            );
        }
        $rules = [
            'data.disabled_features' => ['sometimes', 'array', 'list'],
            'data.disabled_features.*' => ['required', 'string', 'distinct', Rule::enum(PlanFeature::class)],
            'data.price' => FinancialAmount::NON_NEGATIVE_RULES,
            'data.billing_interval' => ['required', Rule::enum(PlanBillingInterval::class)],
        ];

        if ($plan === null) {
            $code = $data['code'] ?? null;
            $data['code'] = is_string($code) ? strtolower(trim($code)) : $code;
            $rules['data.code'] = ['bail', 'required', 'string', 'max:'.self::CODE_LENGTH, 'regex:/\A[a-z0-9]+(?:-[a-z0-9]+)*\z/'];
        }

        foreach (PlanLimit::cases() as $limit) {
            if (($data[$limit->value] ?? null) === '') {
                $data[$limit->value] = null;
            }
            $rules['data.'.$limit->value] = ['bail', 'nullable', 'integer', 'regex:/\A[0-9]+\z/', 'between:0,2147483647'];
        }

        $attributes = CatalogEntryDetails::validate($data, $rules, [
            'data.code' => 'código',
            'data.billing_interval' => 'periodicidade',
            'data.price' => 'preço',
        ]);

        $plan ??= new Plan;
        try {
            $plan->fill($attributes)->saveOrFail();
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['data.code' => 'Já existe um plano com este código.']);
        }

        return $plan;
    }
}
