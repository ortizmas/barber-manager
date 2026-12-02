<?php

namespace App\Actions\Subscriptions;

use App\Enums\PlanChangeTiming;
use App\Enums\SubscriptionStatus;
use App\Models\Subscription;
use App\Models\SubscriptionPlanChange;
use App\Support\Tenancy\TenantContext;
use App\Support\Tenancy\TenantScope;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Ramsey\Uuid\Uuid;

class ChangeSubscriptionPlan
{
    public function handle(Subscription $subscription, array $data, string $requestId): SubscriptionPlanChange
    {
        Gate::authorize('changePlan', $subscription);

        if (($data['timing'] ?? null) instanceof PlanChangeTiming) {
            $data['timing'] = $data['timing']->value;
        }
        $data['reason'] = is_string($data['reason'] ?? null) ? trim($data['reason']) : ($data['reason'] ?? null);
        $values = Validator::make(['data' => $data, 'request_id' => $requestId], [
            'request_id' => ['required', 'uuid'],
            'data.plan_id' => ['required', 'integer', 'min:1'],
            'data.timing' => ['required', Rule::enum(PlanChangeTiming::class)],
            'data.reason' => ['required', 'string', 'max:255', 'not_regex:/\x00/'],
        ], [], [
            'data.plan_id' => 'novo plano',
            'data.timing' => 'início da troca',
            'data.reason' => 'motivo',
        ])->validate()['data'];

        $requestId = strtolower($requestId);
        $timing = PlanChangeTiming::from($values['timing']);
        $tenant = $subscription->tenant;

        return app(TenantContext::class)->run($tenant, fn () => DB::transaction(function () use ($subscription, $tenant, $values, $timing, $requestId): SubscriptionPlanChange {
            DB::selectOne('SELECT pg_advisory_xact_lock(hashtextextended(?, 0))', ['saas-plan-change:'.$requestId]);
            $existing = SubscriptionPlanChange::withoutGlobalScope(TenantScope::class)->where('request_id', $requestId)->first();

            if ($existing !== null) {
                if ($existing->tenant_id !== $tenant->id || $existing->source_subscription_id !== $subscription->id
                    || $existing->created_by !== Auth::id() || $existing->timing !== $timing
                    || $existing->reason !== $values['reason'] || $existing->replacement()->firstOrFail()->plan_id !== (int) $values['plan_id']) {
                    throw ValidationException::withMessages(['data.plan_id' => 'Esta solicitação já registrou outra troca.']);
                }

                return $existing;
            }

            $source = Subscription::query()->lockForUpdate()->findOrFail($subscription->id);
            if ($source->status() !== SubscriptionStatus::Active) {
                throw ValidationException::withMessages(['data.timing' => 'A troca exige uma assinatura vigente.']);
            }

            if ($source->plan_id === (int) $values['plan_id']) {
                throw ValidationException::withMessages(['data.plan_id' => 'Selecione um plano diferente do atual.']);
            }

            if ($source->planChanges()->whereHas('replacement', fn ($query) => $query->whereNull('canceled_at'))->exists()) {
                throw ValidationException::withMessages(['data.timing' => 'Já existe uma troca de plano programada para esta assinatura.']);
            }

            try {
                $startsOn = $timing === PlanChangeTiming::Immediate
                    ? app(CancelSubscription::class)->handle($source, $values['reason'])->canceled_on
                    : $source->ends_on;
                $replacement = app(CreateSubscription::class)->handle([
                    'tenant_id' => $tenant->id,
                    'plan_id' => $values['plan_id'],
                    'starts_on' => $startsOn->toDateString(),
                    'require_payment' => $source->payment_due_on !== null,
                ], Uuid::uuid5(Uuid::NAMESPACE_OID, 'subscription-plan-change:'.$requestId)->toString());
            } catch (ValidationException $exception) {
                $errors = $exception->errors();
                if (isset($errors['reason'])) {
                    throw ValidationException::withMessages(['data.timing' => $errors['reason']]);
                }

                if (isset($errors['data.starts_on'])) {
                    throw ValidationException::withMessages(['data.timing' => $errors['data.starts_on']]);
                }

                if (isset($errors['data.tenant_id'])) {
                    throw ValidationException::withMessages(['data.plan_id' => $errors['data.tenant_id']]);
                }

                throw $exception;
            }

            return SubscriptionPlanChange::query()->create([
                'source_subscription_id' => $source->id,
                'replacement_subscription_id' => $replacement->id,
                'created_by' => Auth::id(),
                'request_id' => $requestId,
                'timing' => $timing,
                'reason' => $values['reason'],
            ]);
        }, attempts: 3));
    }
}
