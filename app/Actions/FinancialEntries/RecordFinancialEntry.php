<?php

namespace App\Actions\FinancialEntries;

use App\Enums\FinancialCategoryType;
use App\Enums\PaymentMethodType;
use App\Models\Branch;
use App\Models\CashSession;
use App\Models\FinancialCategory;
use App\Models\FinancialEntry;
use App\Models\FinancialObligation;
use App\Models\PaymentMethod;
use App\Support\FinancialAmount;
use App\Support\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Ramsey\Uuid\Uuid;

class RecordFinancialEntry
{
    public function handle(array $data, string $requestId): FinancialEntry
    {
        return $this->record($data, $requestId);
    }

    public function forObligation(FinancialObligation $obligation, array $payment): FinancialEntry
    {
        Gate::authorize('update', $obligation);

        return $this->record([
            'branch_id' => $obligation->branch_id,
            'financial_category_id' => $obligation->financial_category_id,
            'type' => $obligation->type,
            'description' => $obligation->description,
            'amount' => $obligation->amount,
            'payment_method_id' => $payment['payment_method_id'] ?? null,
            'occurred_on' => $payment['occurred_on'] ?? null,
        ], Uuid::uuid5(Uuid::NAMESPACE_OID, 'financial-obligation:'.$obligation->request_id)->toString(), $obligation->currency);
    }

    private function record(array $data, string $requestId, ?string $currency = null): FinancialEntry
    {
        Gate::authorize('create', FinancialEntry::class);
        $tenant = app(TenantContext::class)->get();
        $today = CarbonImmutable::now($tenant->timezone)->toDateString();

        $data['amount'] = FinancialAmount::normalize($data['amount'] ?? null);

        $data['description'] = is_string($data['description'] ?? null) ? trim($data['description']) : ($data['description'] ?? null);

        $validated = Validator::make(['data' => $data, 'request_id' => $requestId, 'currency' => $currency], [
            'data.branch_id' => ['required', 'integer', 'min:1'],
            'data.financial_category_id' => ['required', 'integer', 'min:1'],
            'data.payment_method_id' => ['required', 'integer', 'min:1'],
            'data.type' => ['required', Rule::enum(FinancialCategoryType::class)],
            'data.description' => ['required', 'string', 'max:255', 'not_regex:/\x00/'],
            'data.amount' => FinancialAmount::RULES,
            'data.occurred_on' => ['bail', 'required', 'date_format:Y-m-d', 'not_regex:/^0000-/', 'before_or_equal:'.$today],
            'request_id' => ['required', 'uuid'],
            'currency' => ['nullable', 'regex:/^[A-Z]{3}$/'],
        ], [
            'data.amount.regex' => 'Informe um valor positivo com até duas casas decimais.',
        ], [
            'data.branch_id' => 'unidade',
            'data.financial_category_id' => 'categoria',
            'data.payment_method_id' => 'método de pagamento',
            'data.type' => 'tipo',
            'data.description' => 'descrição',
            'data.amount' => 'valor',
            'data.occurred_on' => 'data da movimentação',
        ])->validate()['data'];

        $type = $validated['type'] instanceof FinancialCategoryType
            ? $validated['type'] : FinancialCategoryType::from($validated['type']);
        $attributes = [
            'branch_id' => (int) $validated['branch_id'],
            'financial_category_id' => (int) $validated['financial_category_id'],
            'payment_method_id' => (int) $validated['payment_method_id'],
            'type' => $type,
            'description' => $validated['description'],
            'amount' => FinancialAmount::decimal($validated['amount']),
            'occurred_on' => $validated['occurred_on'],
            'created_by' => Auth::id(),
        ];

        return DB::transaction(function () use ($requestId, $attributes, $tenant, $currency, $today): FinancialEntry {
            $key = ['request_id' => strtolower($requestId)];
            $entry = FinancialEntry::query()->where($key)->first();

            if ($entry === null) {
                $method = $this->validateReferences($attributes, $currency !== null);
                $entryCurrency = $currency ?? $tenant->currency;
                $sessionId = $method->type === PaymentMethodType::Cash && $attributes['occurred_on'] === $today
                    ? CashSession::query()->where('branch_id', $attributes['branch_id'])->where('currency', $entryCurrency)
                        ->whereNull('closed_at')->value('id')
                    : null;

                $entry = FinancialEntry::query()->createOrFirst($key, $attributes + [
                    'currency' => $entryCurrency, 'cash_session_id' => $sessionId,
                ]);
            }

            if ($entry->fill($attributes)->isDirty() || ($currency !== null && $entry->currency !== $currency)) {
                throw ValidationException::withMessages([
                    'data.description' => 'Esta solicitação já gerou outro lançamento. Abra um novo formulário.',
                ]);
            }

            return $entry;
        });
    }

    private function validateReferences(array $attributes, bool $forObligation): PaymentMethod
    {
        $references = [
            'branch_id' => $forObligation ? Branch::withTrashed() : Branch::query()->where('is_active', true),
        ];

        if (! $forObligation) {
            $references['financial_category_id'] = FinancialCategory::query()
                ->where('type', $attributes['type']->value)->where('is_active', true);
        }

        foreach ($references as $field => $query) {
            if ($query->sharedLock()->find($attributes[$field]) === null) {
                throw ValidationException::withMessages([
                    'data.'.$field => 'Selecione uma opção ativa e compatível desta empresa.',
                ]);
            }
        }

        $method = PaymentMethod::query()->where('is_active', true)->sharedLock()->find($attributes['payment_method_id']);

        return $method ?? throw ValidationException::withMessages([
            'data.payment_method_id' => 'Selecione uma opção ativa e compatível desta empresa.',
        ]);
    }
}
