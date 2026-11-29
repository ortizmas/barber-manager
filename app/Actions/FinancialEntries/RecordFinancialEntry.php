<?php

namespace App\Actions\FinancialEntries;

use App\Enums\FinancialCategoryType;
use App\Models\Branch;
use App\Models\FinancialCategory;
use App\Models\FinancialEntry;
use App\Models\PaymentMethod;
use App\Support\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class RecordFinancialEntry
{
    public function handle(array $data, string $requestId): FinancialEntry
    {
        Gate::authorize('create', FinancialEntry::class);
        $tenant = app(TenantContext::class)->get();
        $today = CarbonImmutable::now($tenant->timezone)->toDateString();

        if (is_string($data['amount'] ?? null)) {
            $data['amount'] = str_replace(',', '.', trim($data['amount']));
        }

        $data['description'] = is_string($data['description'] ?? null) ? trim($data['description']) : ($data['description'] ?? null);

        $validated = Validator::make(['data' => $data, 'request_id' => $requestId], [
            'data.branch_id' => ['required', 'integer', 'min:1'],
            'data.financial_category_id' => ['required', 'integer', 'min:1'],
            'data.payment_method_id' => ['required', 'integer', 'min:1'],
            'data.type' => ['required', Rule::enum(FinancialCategoryType::class)],
            'data.description' => ['required', 'string', 'max:255', 'not_regex:/\x00/'],
            'data.amount' => ['bail', 'required', 'string', 'regex:/\A[0-9]{1,10}(?:\.[0-9]{1,2})?\z/', 'numeric', 'gt:0'],
            'data.occurred_on' => ['bail', 'required', 'date_format:Y-m-d', 'not_regex:/^0000-/', 'before_or_equal:'.$today],
            'request_id' => ['required', 'uuid'],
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
        [$integer, $fraction] = array_pad(explode('.', $validated['amount']), 2, '');
        $attributes = [
            'branch_id' => (int) $validated['branch_id'],
            'financial_category_id' => (int) $validated['financial_category_id'],
            'payment_method_id' => (int) $validated['payment_method_id'],
            'type' => $type,
            'description' => $validated['description'],
            'amount' => (ltrim($integer, '0') ?: '0').'.'.str_pad($fraction, 2, '0'),
            'occurred_on' => $validated['occurred_on'],
            'created_by' => Auth::id(),
        ];

        return DB::transaction(function () use ($requestId, $attributes, $tenant): FinancialEntry {
            $key = ['request_id' => strtolower($requestId)];
            $entry = FinancialEntry::query()->where($key)->first();

            if ($entry === null) {
                $this->validateReferences($attributes);
                $entry = FinancialEntry::query()->createOrFirst($key, $attributes + ['currency' => $tenant->currency]);
            }

            if ($entry->fill($attributes)->isDirty()) {
                throw ValidationException::withMessages([
                    'data.description' => 'Esta solicitação já gerou outro lançamento. Abra um novo formulário.',
                ]);
            }

            return $entry;
        });
    }

    private function validateReferences(array $attributes): void
    {
        foreach ([
            'branch_id' => Branch::query(),
            'financial_category_id' => FinancialCategory::query()->where('type', $attributes['type']->value),
            'payment_method_id' => PaymentMethod::query(),
        ] as $field => $query) {
            if ($query->where('is_active', true)->sharedLock()->find($attributes[$field]) === null) {
                throw ValidationException::withMessages([
                    'data.'.$field => 'Selecione uma opção ativa e compatível desta empresa.',
                ]);
            }
        }
    }
}
