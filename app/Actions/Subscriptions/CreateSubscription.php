<?php

namespace App\Actions\Subscriptions;

use App\Enums\PlanBillingInterval;
use App\Enums\TenantStatus;
use App\Models\Plan;
use App\Models\Subscription;
use App\Models\Tenant;
use App\Support\Tenancy\TenantContext;
use App\Support\Tenancy\TenantScope;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

class CreateSubscription
{
    public function handle(array $data, string $requestId): Subscription
    {
        Gate::authorize('create', Subscription::class);

        $values = Validator::make(['data' => $data, 'request_id' => $requestId], [
            'request_id' => ['required', 'uuid'],
            'data.tenant_id' => ['required', 'integer', 'min:1'],
            'data.plan_id' => ['required', 'integer', 'min:1'],
            'data.require_payment' => ['sometimes', 'boolean'],
            'data.starts_on' => ['bail', 'nullable', 'date_format:Y-m-d', 'not_regex:/^0000-/'],
        ], [], [
            'data.tenant_id' => 'empresa',
            'data.plan_id' => 'plano',
            'data.starts_on' => 'início da vigência',
        ])->validate()['data'];

        $requestId = strtolower($requestId);

        try {
            return DB::transaction(function () use ($values, $requestId): Subscription {
                DB::selectOne('SELECT pg_advisory_xact_lock(hashtextextended(?, 0))', ['saas-subscription:'.$requestId]);
                $existing = Subscription::withoutGlobalScope(TenantScope::class)->where('request_id', $requestId)->first();
                $startsOn = $values['starts_on'] ?? null;
                $requirePayment = (bool) ($values['require_payment'] ?? false);
                if ($existing !== null) {
                    if ($existing->tenant_id !== (int) $values['tenant_id'] || $existing->plan_id !== (int) $values['plan_id']
                        || $existing->created_by !== Auth::id() || ($requirePayment && $existing->payment_due_on === null)
                        || (filled($startsOn) && $existing->starts_on->toDateString() !== $startsOn)) {
                        throw ValidationException::withMessages(['data.tenant_id' => 'Esta solicitação já registrou outra assinatura.']);
                    }

                    return $existing;
                }

                $tenant = Tenant::query()->where('status', TenantStatus::Active->value)->sharedLock()->find($values['tenant_id']);
                if ($tenant === null) {
                    throw ValidationException::withMessages(['data.tenant_id' => 'Selecione uma empresa ativa.']);
                }

                $plan = Plan::query()->where('is_active', true)->sharedLock()->find($values['plan_id']);
                if ($plan === null) {
                    throw ValidationException::withMessages(['data.plan_id' => 'Selecione um plano ativo.']);
                }

                $today = CarbonImmutable::now($tenant->timezone)->startOfDay();
                $start = filled($startsOn) ? CarbonImmutable::parse($startsOn, $tenant->timezone)->startOfDay() : $today;
                if ($start < $today) {
                    throw ValidationException::withMessages(['data.starts_on' => 'O início deve ser hoje ou uma data futura no fuso da empresa.']);
                }
                $end = match ($plan->billing_interval) {
                    PlanBillingInterval::Monthly => $start->addMonthNoOverflow(),
                    PlanBillingInterval::Annual => $start->addYearNoOverflow(),
                };

                if ($end->year > 9999) {
                    throw ValidationException::withMessages(['data.starts_on' => 'A data de início precisa permitir o término dentro do calendário suportado.']);
                }

                if ($requirePayment && ! RequireSubscriptionPayment::supportsAmount($plan->price)) {
                    throw ValidationException::withMessages(['data.plan_id' => 'O controle exige um plano com preço entre R$ 0,50 e R$ 999.999,99.']);
                }

                return app(TenantContext::class)->run($tenant, fn () => Subscription::query()->create([
                    'plan_id' => $plan->id,
                    'plan_name' => $plan->name,
                    'billing_interval' => $plan->billing_interval,
                    'price' => $plan->price,
                    'currency' => Plan::CURRENCY,
                    'starts_on' => $start->toDateString(),
                    'ends_on' => $end->toDateString(),
                    'request_id' => $requestId,
                    'created_by' => Auth::id(),
                ] + ($requirePayment ? RequireSubscriptionPayment::attributes($start, $end) : [])));
            }, attempts: 3);
        } catch (QueryException $exception) {
            if ($exception->getCode() !== '23P01') {
                throw $exception;
            }

            throw ValidationException::withMessages(['data.starts_on' => 'A empresa já possui uma assinatura que se sobrepõe à vigência informada.']);
        }
    }
}
