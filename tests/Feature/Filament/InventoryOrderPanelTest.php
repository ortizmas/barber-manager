<?php

namespace Tests\Feature\Filament;

use App\Actions\CashSessions\CloseCashSession;
use App\Actions\CashSessions\OpenCashSession;
use App\Actions\Coupons\SaveCoupon;
use App\Actions\FinancialEntries\VoidFinancialEntry;
use App\Actions\InventoryOrders\RecordInventoryOrder;
use App\Enums\Role;
use App\Filament\Company\Resources\InventoryOrders\Pages\CreateInventoryOrder;
use App\Filament\Company\Resources\InventoryOrders\Pages\ListInventoryOrders;
use App\Models\Branch;
use App\Models\Customer;
use App\Models\FinancialCategory;
use App\Models\InventoryOrder;
use App\Models\PaymentMethod;
use App\Models\Product;
use App\Models\Supplier;
use App\Models\Tenant;
use App\Models\User;
use App\Services\Inventory\StockBalance;
use App\Support\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class InventoryOrderPanelTest extends TestCase
{
    use RefreshDatabase;
    use UpdatesLivewirePage;

    private Tenant $tenant;

    private User $manager;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolePermissionSeeder::class);
        $this->tenant = Tenant::factory()->create(['currency' => 'BRL', 'timezone' => 'America/Manaus']);
        $this->manager = $this->signIn($this->tenant);
        $this->travelTo(CarbonImmutable::parse('2026-12-07 02:00:00 UTC'));
    }

    public function test_records_multi_item_purchase_and_sale_through_the_panel(): void
    {
        $data = $this->fixture($this->tenant);
        $other = Tenant::factory()->create();

        $this->submit($this->purchase($data) + ['tenant_id' => $other->id]);
        $this->assertDatabaseHas('inventory_orders', [
            'tenant_id' => $this->tenant->id,
            'type' => 'purchase',
            'supplier_id' => $data['supplier_id'],
            'created_by' => $this->manager->id,
            'total' => '25.62',
            'occurred_on' => '2026-12-06',
        ]);
        $this->assertDatabaseHas('financial_entries', ['type' => 'expense', 'amount' => '25.62']);

        $this->submit($this->sale($data));
        $this->assertDatabaseHas('inventory_orders', [
            'type' => 'sale', 'customer_id' => $data['customer_id'], 'total' => '49.99',
        ]);
        $this->assertDatabaseHas('financial_entries', ['type' => 'income', 'amount' => '49.99']);
        $this->assertDatabaseCount('inventory_order_items', 4);
        $this->assertDatabaseCount('stock_movements', 4);

        $order = $this->inTenant(function () use ($data): InventoryOrder {
            $sale = InventoryOrder::query()->where('type', 'sale')->sole();
            $this->assertSame(['20.00', '9.99'], $sale->items()->orderBy('product_id')->pluck('unit_price')->all());
            $this->assertSame(1, app(StockBalance::class)->available($data['branch_id'], $data['product_ids'][0]));
            $this->assertSame(2, app(StockBalance::class)->available($data['branch_id'], $data['product_ids'][1]));

            return $sale;
        });

        $this->get($this->url())->assertOk()->assertSee('Distribuidora Local')->assertSee('Cliente Local');
        $this->get($this->url('/'.$order->id))->assertOk()->assertSee('Pomada')->assertSee('Escova')->assertSee('49,99');
    }

    public function test_sales_form_applies_a_coupon(): void
    {
        $data = $this->fixture($this->tenant);
        $this->inTenant(function () use ($data): void {
            app(RecordInventoryOrder::class)->handle($this->purchase($data), (string) Str::uuid());
            app(SaveCoupon::class)->handle([
                'code' => 'PRODUTO5', 'type' => 'fixed', 'discount_value' => '5.00', 'is_active' => true,
            ]);
        });

        $this->submit(['coupon_code' => 'produto5'] + $this->sale($data));

        $this->assertDatabaseHas('inventory_orders', ['type' => 'sale', 'total' => '44.99']);
        $this->assertDatabaseHas('coupon_redemptions', [
            'code' => 'PRODUTO5', 'gross_amount' => '49.99', 'discount_amount' => '5.00', 'net_amount' => '44.99',
        ]);
    }

    public function test_rolls_back_all_items_on_insufficient_stock_or_financial_failure(): void
    {
        $data = $this->fixture($this->tenant);

        $this->inTenant(function () use ($data): void {
            $action = app(RecordInventoryOrder::class);
            $action->handle($this->purchase($data), (string) Str::uuid());

            $sale = $this->sale($data);
            $sale['items']['second']['quantity'] = 4;
            $this->assertInvalid(fn () => $action->handle($sale, (string) Str::uuid()), 'data.items.second.quantity');
            $this->assertInvalid(fn () => $action->handle([
                'financial_category_id' => $data['expense_id'],
            ] + $this->sale($data), (string) Str::uuid()), 'data.financial_category_id');
            $this->assertSame(3, app(StockBalance::class)->available($data['branch_id'], $data['product_ids'][0]));
            $this->assertSame(3, app(StockBalance::class)->available($data['branch_id'], $data['product_ids'][1]));
        });

        $this->assertDatabaseCount('inventory_orders', 1);
        $this->assertDatabaseCount('inventory_order_items', 2);
        $this->assertDatabaseCount('stock_movements', 2);
        $this->assertDatabaseCount('financial_entries', 1);
    }

    public function test_cash_requires_an_open_session_and_contributes_to_closing(): void
    {
        $data = $this->fixture($this->tenant);

        $this->inTenant(function () use ($data): void {
            $action = app(RecordInventoryOrder::class);
            $purchase = ['payment_method_id' => $data['cash_id']] + $this->purchase($data);
            $this->assertInvalid(fn () => $action->handle($purchase, (string) Str::uuid()), 'data.payment_method_id');
            $this->assertDatabaseEmpty('stock_movements');
            $this->assertDatabaseEmpty('inventory_orders');
            $this->assertDatabaseEmpty('financial_entries');

            $session = app(OpenCashSession::class)->handle([
                'branch_id' => $data['branch_id'], 'opening_amount' => '50.00',
            ], (string) Str::uuid());

            $order = $action->handle($purchase, (string) Str::uuid());
            $entry = $order->financialEntry()->sole();
            $this->assertSame($session->id, $entry->cash_session_id);
            $this->assertInvalid(fn () => app(VoidFinancialEntry::class)->handle($entry, 'Cancelar compra'), 'reason');
            $this->assertNull($entry->refresh()->voided_at);

            $sale = $action->handle(['payment_method_id' => $data['cash_id']] + $this->sale($data), (string) Str::uuid());
            $this->assertSame($session->id, $sale->financialEntry()->sole()->cash_session_id);
            $closed = app(CloseCashSession::class)->handle($session, '74.37');
            $this->assertSame('74.37', $closed->expected_amount);
            $this->assertSame('0.00', $closed->difference_amount);
        });
    }

    public function test_retry_preserves_the_original_price_and_blocks_a_changed_request(): void
    {
        $data = $this->fixture($this->tenant);
        $this->inTenant(function () use ($data): void {
            $action = app(RecordInventoryOrder::class);
            $action->handle($this->purchase($data), (string) Str::uuid());
            $request = (string) Str::uuid();
            $sale = $this->sale($data);
            $original = $action->handle($sale, $request);
            Product::query()->findOrFail($data['product_ids'][0])->update(['price' => '25.00']);
            $this->assertSame($original->id, $action->handle(['items' => array_reverse($sale['items'])] + $sale, $request)->id);
            $this->assertSame('49.99', $original->refresh()->total);
            $sale['items']['first']['quantity'] = 1;
            $this->assertInvalid(fn () => $action->handle($sale, $request), 'data.items');
        });

        $this->assertDatabaseCount('inventory_orders', 2);
        $this->assertDatabaseCount('stock_movements', 4);
        $this->assertDatabaseCount('financial_entries', 2);
    }

    public function test_denies_cross_tenant_links_and_rechecks_panel_permissions(): void
    {
        $local = $this->fixture($this->tenant);
        $other = Tenant::factory()->create();
        $foreign = $this->fixture($other, 'Externa');
        $this->signIn($other);
        $externalOrder = $this->inTenant(fn () => app(RecordInventoryOrder::class)
            ->handle($this->purchase($foreign), (string) Str::uuid()), $other);
        $this->actingAs($this->manager);

        $this->inTenant(function () use ($local, $foreign): void {
            $action = app(RecordInventoryOrder::class);
            $purchase = $this->purchase($local);
            $this->assertInvalid(fn () => $action->handle(['supplier_id' => $foreign['supplier_id']] + $purchase, (string) Str::uuid()), 'data.supplier_id');
            $this->assertInvalid(fn () => $action->handle(['payment_method_id' => $foreign['pix_id']] + $purchase, (string) Str::uuid()), 'data.payment_method_id');
            $this->assertInvalid(fn () => $action->handle(['customer_id' => $foreign['customer_id']] + $this->sale($local), (string) Str::uuid()), 'data.customer_id');
            $purchase['items']['first']['product_id'] = $foreign['product_ids'][0];
            $this->assertInvalid(fn () => $action->handle($purchase, (string) Str::uuid()), 'data.items.first.product_id');
        });

        $page = $this->get($this->url())->assertOk()->assertDontSee('Distribuidora Externa');
        $this->get($this->url('/'.$externalOrder->id))->assertNotFound();
        $this->get('/painel/'.$other->slug.'/compras-e-vendas')->assertNotFound();
        $create = $this->get($this->url('/criar'))->assertOk();
        $this->manager->syncRoles([Role::Receptionist->value]);
        $this->updatePage($page, ListInventoryOrders::class, ['tableSearch' => 'Externa'])->assertForbidden();
        $this->updatePage($create, CreateInventoryOrder::class, [], 'create')->assertForbidden();
        $this->assertDatabaseCount('inventory_orders', 1);
        $this->assertDatabaseCount('financial_entries', 1);
    }

    private function submit(array $data): void
    {
        $page = $this->get($this->url('/criar'))->assertOk();
        $selected = $this->updatePage($page, CreateInventoryOrder::class, ['data.type' => $data['type']])->assertOk();
        unset($data['type']);

        $updates = collect($data)->mapWithKeys(fn ($value, $field) => ['data.'.$field => $value])->all();
        $response = $this->updateSnapshot($selected->json('components.0.snapshot'), $updates, 'create')->assertOk();
        $errors = json_decode($response->json('components.0.snapshot'), true, flags: JSON_THROW_ON_ERROR)['memo']['errors'];
        $this->assertEmpty($errors, json_encode($errors));
        $response->assertJsonStructure(['components' => [['effects' => ['redirect']]]]);
    }

    private function assertInvalid(\Closure $call, string $field): void
    {
        try {
            $call();
            self::fail('A operação deveria ser rejeitada.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey($field, $exception->errors());
        }
    }

    private function signIn(Tenant $tenant): User
    {
        $user = User::factory()->forTenant($tenant)->create()->assignRole(Role::Manager->value);
        $this->actingAs($user);

        return $user;
    }

    private function inTenant(\Closure $callback, ?Tenant $tenant = null): mixed
    {
        return app(TenantContext::class)->run($tenant ?? $this->tenant, $callback);
    }

    private function fixture(Tenant $tenant, string $suffix = 'Local'): array
    {
        return $this->inTenant(fn () => [
            'branch_id' => Branch::factory()->for($tenant)->create(['is_active' => true])->id,
            'supplier_id' => Supplier::query()->create(['name' => 'Distribuidora '.$suffix])->id,
            'customer_id' => Customer::query()->create(['name' => 'Cliente '.$suffix])->id,
            'income_id' => FinancialCategory::query()->create(['name' => 'Venda', 'type' => 'income'])->id,
            'expense_id' => FinancialCategory::query()->create(['name' => 'Compra', 'type' => 'expense'])->id,
            'pix_id' => PaymentMethod::query()->create(['name' => 'Pix', 'type' => 'pix'])->id,
            'cash_id' => PaymentMethod::query()->create(['name' => 'Dinheiro', 'type' => 'cash'])->id,
            'product_ids' => [
                Product::query()->create(['name' => 'Pomada', 'sku' => 'PM', 'price' => '20.00'])->id,
                Product::query()->create(['name' => 'Escova', 'sku' => 'ES', 'price' => '9.99'])->id,
            ],
        ], $tenant);
    }

    private function purchase(array $data): array
    {
        return [
            'type' => 'purchase',
            'branch_id' => $data['branch_id'],
            'supplier_id' => $data['supplier_id'],
            'financial_category_id' => $data['expense_id'],
            'payment_method_id' => $data['pix_id'],
            'items' => [
                'first' => ['product_id' => $data['product_ids'][0], 'quantity' => 3, 'unit_price' => '5,01'],
                'second' => ['product_id' => $data['product_ids'][1], 'quantity' => 3, 'unit_price' => '3.53'],
            ],
        ];
    }

    private function sale(array $data): array
    {
        return [
            'type' => 'sale',
            'branch_id' => $data['branch_id'],
            'customer_id' => $data['customer_id'],
            'financial_category_id' => $data['income_id'],
            'payment_method_id' => $data['pix_id'],
            'items' => [
                'first' => ['product_id' => $data['product_ids'][0], 'quantity' => 2],
                'second' => ['product_id' => $data['product_ids'][1], 'quantity' => 1],
            ],
        ];
    }

    private function url(string $suffix = ''): string
    {
        return '/painel/'.$this->tenant->slug.'/compras-e-vendas'.$suffix;
    }
}
