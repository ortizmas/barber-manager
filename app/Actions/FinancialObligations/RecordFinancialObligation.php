<?php

namespace App\Actions\FinancialObligations;

use App\Enums\FinancialCategoryType;
use App\Models\Branch;
use App\Models\FinancialCategory;
use App\Models\FinancialObligation;
use App\Support\FinancialAmount;
use App\Support\Tenancy\TenantContext;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class RecordFinancialObligation
{
    public function handle(array $data, string $requestId): FinancialObligation
    {
        Gate::authorize('create', FinancialObligation::class);
        $tenant = app(TenantContext::class)->get();

        $data['amount'] = FinancialAmount::normalize($data['amount'] ?? null);

        $data['description'] = is_string($data['description'] ?? null) ? trim($data['description']) : ($data['description'] ?? null);

        $validated = Validator::make(['data' => $data, 'request_id' => $requestId], [
            'data.branch_id' => ['required', 'integer', 'min:1'],
            'data.financial_category_id' => ['required', 'integer', 'min:1'],
            'data.type' => ['required', Rule::enum(FinancialCategoryType::class)],
            'data.description' => ['required', 'string', 'max:255', 'not_regex:/\x00/'],
            'data.amount' => FinancialAmount::RULES,
            'data.due_on' => ['bail', 'required', 'date_format:Y-m-d', 'not_regex:/^0000-/'],
            'request_id' => ['required', 'uuid'],
        ], [
            'data.amount.regex' => 'Informe um valor positivo com até duas casas decimais.',
        ], [
            'data.branch_id' => 'unidade',
            'data.financial_category_id' => 'categoria',
            'data.type' => 'tipo',
            'data.description' => 'descrição',
            'data.amount' => 'valor',
            'data.due_on' => 'vencimento',
        ])->validate()['data'];

        $type = $validated['type'] instanceof FinancialCategoryType
            ? $validated['type'] : FinancialCategoryType::from($validated['type']);
        $attributes = [
            'branch_id' => (int) $validated['branch_id'],
            'financial_category_id' => (int) $validated['financial_category_id'],
            'type' => $type,
            'description' => $validated['description'],
            'amount' => FinancialAmount::decimal($validated['amount']),
            'due_on' => $validated['due_on'],
            'created_by' => Auth::id(),
        ];

        return DB::transaction(function () use ($requestId, $attributes, $tenant): FinancialObligation {
            $key = ['request_id' => strtolower($requestId)];
            $obligation = FinancialObligation::query()->where($key)->first();

            if ($obligation === null) {
                $this->validateReferences($attributes);
                $obligation = FinancialObligation::query()->createOrFirst($key, $attributes + ['currency' => $tenant->currency]);
            }

            if ($obligation->fill($attributes)->isDirty()) {
                throw ValidationException::withMessages([
                    'data.description' => 'Esta solicitação já gerou outra conta. Abra um novo formulário.',
                ]);
            }

            return $obligation;
        });
    }

    private function validateReferences(array $attributes): void
    {
        foreach ([
            'branch_id' => Branch::query(),
            'financial_category_id' => FinancialCategory::query()->where('type', $attributes['type']->value),
        ] as $field => $query) {
            if ($query->where('is_active', true)->sharedLock()->find($attributes[$field]) === null) {
                throw ValidationException::withMessages([
                    'data.'.$field => 'Selecione uma opção ativa e compatível desta empresa.',
                ]);
            }
        }
    }
}
