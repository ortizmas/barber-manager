<?php

namespace App\Actions\StockMovements;

use App\Enums\StockMovementType;
use App\Models\Branch;
use App\Models\Product;
use App\Models\StockMovement;
use App\Models\Supplier;
use App\Services\Inventory\StockBalance;
use App\Support\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class RecordStockMovement
{
    public const MAX_QUANTITY = 2147483647;

    public function handle(array $data, string $requestId): StockMovement
    {
        Gate::authorize('create', StockMovement::class);

        $tenant = app(TenantContext::class)->get();
        $today = CarbonImmutable::now($tenant->timezone)->toDateString();
        if (($data['type'] ?? null) instanceof StockMovementType) {
            $data['type'] = $data['type']->value;
        }

        $data['reason'] = is_string($data['reason'] ?? null) ? trim($data['reason']) : ($data['reason'] ?? null);
        $validated = Validator::make(['data' => $data, 'request_id' => $requestId], [
            'data.branch_id' => ['required', 'integer', 'min:1'],
            'data.product_id' => ['required', 'integer', 'min:1'],
            'data.supplier_id' => ['nullable', 'prohibited_if:data.type,outbound', 'integer', 'min:1'],
            'data.type' => ['required', 'string', Rule::enum(StockMovementType::class)],
            'data.quantity' => ['bail', 'required', 'integer', 'regex:/\A[0-9]+\z/', 'between:1,'.self::MAX_QUANTITY],
            'data.occurred_on' => ['bail', 'required', 'date_format:Y-m-d', 'not_regex:/^0000-/', 'before_or_equal:'.$today],
            'data.reason' => ['required', 'string', 'max:255', 'not_regex:/\x00/'],
            'request_id' => ['required', 'uuid'],
        ], [
            'data.supplier_id.prohibited_if' => 'O fornecedor pode ser informado em entradas de estoque.',
        ], [
            'data.branch_id' => 'unidade',
            'data.product_id' => 'produto',
            'data.supplier_id' => 'fornecedor',
            'data.type' => 'tipo',
            'data.quantity' => 'quantidade',
            'data.occurred_on' => 'data da movimentação',
            'data.reason' => 'motivo',
        ])->validate()['data'];

        $attributes = [
            'branch_id' => (int) $validated['branch_id'],
            'product_id' => (int) $validated['product_id'],
            'supplier_id' => isset($validated['supplier_id']) ? (int) $validated['supplier_id'] : null,
            'created_by' => Auth::id(),
            'type' => StockMovementType::from($validated['type']),
            'quantity' => (int) $validated['quantity'],
            'occurred_on' => $validated['occurred_on'],
            'reason' => $validated['reason'],
        ];

        return DB::transaction(function () use ($requestId, $attributes, $tenant): StockMovement {
            $key = ['request_id' => strtolower($requestId)];
            $movement = StockMovement::query()->where($key)->first();

            if ($movement === null) {
                // Check the ledger after acquiring the lock so competing writes see committed quantities.
                DB::selectOne('SELECT pg_advisory_xact_lock(hashtextextended(?, 0))', [
                    "stock-movement:{$tenant->id}:{$attributes['branch_id']}:{$attributes['product_id']}",
                ]);
                $movement = StockMovement::query()->where($key)->first();

                if ($movement === null) {
                    $this->validateReferences($attributes);
                    $this->validateBalance($attributes);
                    $movement = StockMovement::query()->createOrFirst($key, $attributes);
                }
            }

            if ($movement->fill($attributes)->isDirty()) {
                throw ValidationException::withMessages([
                    'data.reason' => 'Esta solicitação já registrou outra movimentação. Abra um novo formulário.',
                ]);
            }

            return $movement;
        });
    }

    private function validateBalance(array $attributes): void
    {
        if ($attributes['type'] !== StockMovementType::Outbound) {
            return;
        }

        $available = max(0, app(StockBalance::class)->available($attributes['branch_id'], $attributes['product_id']));

        if ($attributes['quantity'] > $available) {
            throw ValidationException::withMessages([
                'data.quantity' => "Saldo insuficiente. Disponível nesta unidade: {$available}.",
            ]);
        }
    }

    private function validateReferences(array $attributes): void
    {
        $references = [
            'branch_id' => Branch::query(),
            'product_id' => Product::query(),
        ];

        if ($attributes['supplier_id'] !== null) {
            $references['supplier_id'] = Supplier::query();
        }

        foreach ($references as $field => $query) {
            if ($query->where('is_active', true)->sharedLock()->find($attributes[$field]) === null) {
                throw ValidationException::withMessages([
                    'data.'.$field => 'Selecione uma opção ativa desta empresa.',
                ]);
            }
        }
    }
}
