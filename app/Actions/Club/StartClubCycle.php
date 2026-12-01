<?php

namespace App\Actions\Club;

use App\Actions\FinancialEntries\RecordFinancialEntry;
use App\Enums\FinancialCategoryType;
use App\Models\ClubCycle;
use App\Models\ClubPlan;
use App\Models\Customer;
use App\Models\Service;
use App\Support\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Ramsey\Uuid\Uuid;

class StartClubCycle
{
    public function handle(array $data, string $requestId): ClubCycle
    {
        Gate::authorize('create', ClubCycle::class);
        $validated = Validator::make(['data' => $data, 'request_id' => $requestId], [
            'request_id' => ['required', 'uuid'],
            'data.customer_id' => ['required', 'integer', 'min:1'],
            'data.club_plan_id' => ['required', 'integer', 'min:1'],
            'data.branch_id' => ['required', 'integer', 'min:1'],
            'data.financial_category_id' => ['required', 'integer', 'min:1'],
            'data.payment_method_id' => ['required', 'integer', 'min:1'],
        ], [], [
            'data.customer_id' => 'cliente',
            'data.club_plan_id' => 'plano',
            'data.branch_id' => 'unidade',
            'data.financial_category_id' => 'categoria de receita',
            'data.payment_method_id' => 'método de pagamento',
        ])->validate()['data'];
        $ids = array_map('intval', $validated);
        $requestId = strtolower($requestId);
        $tenant = app(TenantContext::class)->get();

        return DB::transaction(function () use ($ids, $requestId, $tenant): ClubCycle {
            DB::selectOne('SELECT pg_advisory_xact_lock(hashtextextended(?, 0))', ["club-cycle:{$tenant->id}:{$requestId}"]);
            $existing = ClubCycle::query()->where('request_id', $requestId)->first();
            if ($existing !== null) {
                $entry = $existing->financialEntry()->firstOrFail();
                if ($entry->created_by !== Auth::id() || $existing->customer_id !== $ids['customer_id']
                    || $existing->club_plan_id !== $ids['club_plan_id'] || $entry->branch_id !== $ids['branch_id']
                    || $entry->financial_category_id !== $ids['financial_category_id'] || $entry->payment_method_id !== $ids['payment_method_id']) {
                    throw ValidationException::withMessages(['data.customer_id' => 'Esta solicitação já registrou outro ciclo.']);
                }

                return $existing;
            }

            $customer = Customer::query()->where('is_active', true)->lockForUpdate()->find($ids['customer_id']);
            if ($customer === null) {
                throw ValidationException::withMessages(['data.customer_id' => 'Selecione um cliente ativo desta empresa.']);
            }

            $today = CarbonImmutable::now($tenant->timezone)->startOfDay();
            if (ClubCycle::query()->where('customer_id', $customer->id)->where('expires_on', '>', $today->toDateString())->exists()) {
                throw ValidationException::withMessages(['data.customer_id' => 'O cliente já tem um ciclo vigente no clube.']);
            }

            $plan = ClubPlan::query()->where('is_active', true)->sharedLock()->find($ids['club_plan_id']);
            if ($plan === null || ! Service::query()->whereKey($plan->service_id)->where('is_active', true)->sharedLock()->first()) {
                throw ValidationException::withMessages(['data.club_plan_id' => 'Selecione um plano ativo com serviço ativo desta empresa.']);
            }

            $entry = app(RecordFinancialEntry::class)->handle([
                'branch_id' => $ids['branch_id'],
                'financial_category_id' => $ids['financial_category_id'],
                'payment_method_id' => $ids['payment_method_id'],
                'type' => FinancialCategoryType::Income,
                'description' => 'Mensalidade do clube #'.$plan->id,
                'amount' => $plan->price,
                'occurred_on' => $today->toDateString(),
            ], Uuid::uuid5(Uuid::NAMESPACE_OID, 'club-cycle-financial:'.$requestId)->toString(), requireOpenCashSession: true);

            return ClubCycle::query()->create([
                'club_plan_id' => $plan->id,
                'customer_id' => $customer->id,
                'service_id' => $plan->service_id,
                'financial_entry_id' => $entry->id,
                'request_id' => $requestId,
                'plan_name' => $plan->name,
                'visit_limit' => $plan->visit_limit,
                'starts_on' => $today->toDateString(),
                'expires_on' => $today->addMonthNoOverflow()->toDateString(),
            ]);
        }, attempts: 3);
    }
}
