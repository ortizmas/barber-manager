<?php

namespace App\Actions\InventoryOrders;

use App\Actions\Coupons\ApplyCoupon;
use App\Actions\FinancialEntries\RecordFinancialEntry;
use App\Actions\Loyalty\CreditLoyaltyPoints;
use App\Actions\StockMovements\RecordStockMovement;
use App\Enums\InventoryOrderType;
use App\Models\Customer;
use App\Models\InventoryOrder;
use App\Models\Product;
use App\Services\Inventory\StockBalance;
use App\Support\FinancialAmount;
use App\Support\Tenancy\TenantContext;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Ramsey\Uuid\Uuid;

class RecordInventoryOrder
{
    public const MAX_ITEMS = 25;

    public function handle(array $data, string $requestId): InventoryOrder
    {
        Gate::authorize('create', InventoryOrder::class);

        $data = $this->validate($data, $requestId);
        $items = $data['items'];
        unset($data['items']);
        $tenant = app(TenantContext::class)->get();
        $requestId = strtolower($requestId);
        $requestHash = hash('sha256', json_encode([$data, array_values($items)], JSON_THROW_ON_ERROR));

        return DB::transaction(function () use ($data, $items, $tenant, $requestId, $requestHash): InventoryOrder {
            DB::selectOne('SELECT pg_advisory_xact_lock(hashtextextended(?, 0))', ["inventory-order:{$tenant->id}:{$requestId}"]);
            $existing = InventoryOrder::query()->where('request_id', $requestId)->first();

            if ($existing !== null) {
                if ($existing->request_hash !== $requestHash) {
                    throw ValidationException::withMessages(['data.items' => 'Esta solicitação já registrou outra operação. Abra um novo formulário.']);
                }

                return $existing;
            }

            $stock = app(StockBalance::class);
            foreach ($items as $item) {
                $stock->lockForMovement($data['branch_id'], $item['product_id']);
            }

            if ($data['customer_id'] !== null
                && Customer::query()->where('is_active', true)->sharedLock()->find($data['customer_id']) === null) {
                throw ValidationException::withMessages(['data.customer_id' => 'Selecione um cliente ativo desta empresa.']);
            }

            [$lines, $total] = $this->priceItems($items);
            $type = InventoryOrderType::from($data['type']);
            $date = CarbonImmutable::now($tenant->timezone)->toDateString();
            $description = $type->getLabel().' de produtos';
            $coupon = app(ApplyCoupon::class);
            $quote = $coupon->quote($data['coupon_code'] ?? null, $total, $tenant->currency, $date);
            $total = $quote['net'] ?? $total;

            foreach ($lines as $key => $line) {
                $lines[$key]['branch_id'] = $data['branch_id'];
                $lines[$key]['stock_movement_id'] = $this->recordMovement($key, $line, $data, $type, $date, $description, $requestId);
            }

            $entry = app(RecordFinancialEntry::class)->handle([
                'branch_id' => $data['branch_id'],
                'financial_category_id' => $data['financial_category_id'],
                'payment_method_id' => $data['payment_method_id'],
                'type' => $type->financialType(),
                'description' => $description,
                'amount' => $total,
                'occurred_on' => $date,
            ], Uuid::uuid5(Uuid::NAMESPACE_OID, 'inventory-order-financial:'.$requestId)->toString(), requireOpenCashSession: true);

            $order = InventoryOrder::query()->create([
                'branch_id' => $data['branch_id'],
                'supplier_id' => $data['supplier_id'],
                'customer_id' => $data['customer_id'],
                'financial_entry_id' => $entry->id,
                'created_by' => $data['created_by'],
                'request_id' => $requestId,
                'request_hash' => $requestHash,
                'type' => $type,
                'occurred_on' => $date,
                'currency' => $entry->currency,
                'total' => $total,
            ]);

            $order->items()->createMany(array_values($lines));
            $coupon->record($quote, $entry);
            if ($type === InventoryOrderType::Sale && $order->customer_id !== null) {
                app(CreditLoyaltyPoints::class)->handle($entry);
            }

            return $order;
        }, attempts: 3);
    }

    private function validate(array $data, string $requestId): array
    {
        if (($data['type'] ?? null) instanceof InventoryOrderType) {
            $data['type'] = $data['type']->value;
        }

        $isPurchase = ($data['type'] ?? null) === InventoryOrderType::Purchase->value;
        $code = ApplyCoupon::validateCode($data['coupon_code'] ?? null);
        if ($isPurchase && $code !== null) {
            throw ValidationException::withMessages(['data.coupon_code' => 'Cupons podem ser utilizados em vendas.']);
        }

        if ($isPurchase && is_array($data['items'] ?? null)) {
            foreach ($data['items'] as $key => $item) {
                if (is_array($item)) {
                    $data['items'][$key]['unit_price'] = FinancialAmount::normalize($item['unit_price'] ?? null);
                }
            }
        }

        $validated = Validator::make(['data' => $data, 'request_id' => $requestId], [
            'request_id' => ['required', 'uuid'],
            'data.type' => ['required', 'string', Rule::enum(InventoryOrderType::class)],
            'data.branch_id' => ['required', 'integer', 'min:1'],
            'data.supplier_id' => ['required_if:data.type,purchase', 'prohibited_if:data.type,sale', 'nullable', 'integer', 'min:1'],
            'data.customer_id' => ['prohibited_if:data.type,purchase', 'nullable', 'integer', 'min:1'],
            'data.financial_category_id' => ['required', 'integer', 'min:1'],
            'data.payment_method_id' => ['required', 'integer', 'min:1'],
            'data.items' => ['required', 'array', 'min:1', 'max:'.self::MAX_ITEMS],
            'data.items.*' => ['required', 'array:product_id,quantity,unit_price'],
            'data.items.*.product_id' => ['required', 'integer', 'min:1', 'distinct'],
            'data.items.*.quantity' => ['bail', 'required', 'integer', 'regex:/\A[0-9]+\z/', 'between:1,'.RecordStockMovement::MAX_QUANTITY],
            'data.items.*.unit_price' => $isPurchase ? FinancialAmount::NON_NEGATIVE_RULES : ['prohibited'],
        ], [
            'data.items.*.product_id.distinct' => 'Informe cada produto uma única vez.',
            'data.items.*.unit_price.regex' => 'Informe um custo não negativo com até duas casas decimais.',
        ], [
            'data.type' => 'tipo',
            'data.branch_id' => 'unidade',
            'data.supplier_id' => 'fornecedor',
            'data.customer_id' => 'cliente',
            'data.financial_category_id' => 'categoria financeira',
            'data.payment_method_id' => 'método de pagamento',
            'data.items' => 'itens',
            'data.items.*.product_id' => 'produto',
            'data.items.*.quantity' => 'quantidade',
            'data.items.*.unit_price' => 'custo unitário',
        ])->validate()['data'];

        $items = array_map(fn (array $item): array => [
            'product_id' => (int) $item['product_id'],
            'quantity' => (int) $item['quantity'],
            'unit_price' => $isPurchase ? FinancialAmount::decimal($item['unit_price']) : null,
        ], $validated['items']);
        uasort($items, fn (array $left, array $right): int => $left['product_id'] <=> $right['product_id']);

        return [
            'type' => $validated['type'],
            'branch_id' => (int) $validated['branch_id'],
            'supplier_id' => isset($validated['supplier_id']) ? (int) $validated['supplier_id'] : null,
            'customer_id' => isset($validated['customer_id']) ? (int) $validated['customer_id'] : null,
            'financial_category_id' => (int) $validated['financial_category_id'],
            'payment_method_id' => (int) $validated['payment_method_id'],
            'created_by' => Auth::id(),
            'items' => $items,
        ] + ($code === null ? [] : ['coupon_code' => $code]);
    }

    private function priceItems(array $items): array
    {
        $products = Product::query()->where('is_active', true)
            ->whereKey(array_column($items, 'product_id'))->orderBy('id')->sharedLock()->get()->keyBy('id');
        $total = BigDecimal::zero();

        foreach ($items as $key => $item) {
            $product = $products->get($item['product_id']);
            if ($product === null) {
                throw ValidationException::withMessages(['data.items.'.$key.'.product_id' => 'Selecione um produto ativo desta empresa.']);
            }

            $unitPrice = $item['unit_price'] ?? $product->price;
            $items[$key]['unit_price'] = $unitPrice;
            $total = $total->plus(BigDecimal::of($unitPrice)->multipliedBy($item['quantity']));
        }

        if ($total->isLessThanOrEqualTo('0') || $total->isGreaterThanOrEqualTo('10000000000')) {
            throw ValidationException::withMessages(['data.items' => 'O total deve ser positivo e ter até dez dígitos inteiros.']);
        }

        return [$items, (string) $total];
    }

    private function recordMovement(int|string $key, array $line, array $data, InventoryOrderType $type, string $date, string $description, string $requestId): int
    {
        try {
            return app(RecordStockMovement::class)->handle([
                'branch_id' => $data['branch_id'],
                'supplier_id' => $data['supplier_id'],
                'product_id' => $line['product_id'],
                'quantity' => $line['quantity'],
                'type' => $type->stockType(),
                'occurred_on' => $date,
                'reason' => $description,
            ], Uuid::uuid5(Uuid::NAMESPACE_OID, "inventory-order-item:{$requestId}:{$line['product_id']}")->toString())->id;
        } catch (ValidationException $exception) {
            $errors = $exception->errors();

            foreach (['product_id', 'quantity'] as $field) {
                if (isset($errors['data.'.$field])) {
                    $errors["data.items.{$key}.{$field}"] = $errors['data.'.$field];
                    unset($errors['data.'.$field]);
                }
            }

            throw ValidationException::withMessages($errors);
        }
    }
}
