<?php

namespace Tests\Feature\Filament;

use App\Actions\Coupons\SaveCoupon;
use App\Actions\InventoryOrders\RecordInventoryOrder;
use App\Enums\Role;
use App\Filament\Company\Resources\Coupons\Pages\CreateCoupon;
use App\Filament\Company\Resources\Coupons\Pages\ListCoupons;
use App\Models\Branch;
use App\Models\FinancialCategory;
use App\Models\PaymentMethod;
use App\Models\Product;
use App\Models\Supplier;
use App\Models\Tenant;
use App\Models\User;
use App\Support\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class CouponPanelTest extends TestCase
{
    use RefreshDatabase;
    use UpdatesLivewirePage;

    private Tenant $tenant;

    private User $manager;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolePermissionSeeder::class);
        $this->tenant = Tenant::factory()->create(['timezone' => 'America/Manaus', 'currency' => 'BRL']);
        $this->manager = $this->signIn($this->tenant);
        $this->travelTo(CarbonImmutable::parse('2026-12-07 02:00:00 UTC'));
    }

    public function test_coupon_panel_normalizes_codes_and_enforces_tenant_permissions(): void
    {
        $other = Tenant::factory()->create();
        $this->signIn($other);
        $foreign = $this->inTenant(fn () => app(SaveCoupon::class)->handle(['code' => 'EXTERNO'] + $this->coupon()), $other);
        $this->actingAs($this->manager);
        $create = $this->get($this->url('/criar'))->assertOk();
        $response = $this->updatePage($create, CreateCoupon::class, [
            'data.code' => ' oferta ',
            'data.type' => 'percentage',
            'data.discount_value' => '12,50',
            'data.tenant_id' => $other->id,
        ], 'create')->assertOk();
        $errors = json_decode($response->json('components.0.snapshot'), true, flags: JSON_THROW_ON_ERROR)['memo']['errors'];
        $this->assertEmpty($errors, json_encode($errors));
        $this->assertDatabaseHas('coupons', ['tenant_id' => $this->tenant->id, 'code' => 'OFERTA', 'discount_value' => '12.50']);
        $this->inTenant(fn () => $this->assertInvalid(fn () => app(SaveCoupon::class)->handle(['code' => 'oferta'] + $this->coupon())));
        $page = $this->get($this->url())->assertOk()->assertSee('OFERTA')->assertDontSee('EXTERNO');
        $this->get($this->url('/'.$foreign->id.'/editar'))->assertNotFound();
        $this->manager->syncRoles([Role::Receptionist->value]);
        $this->updatePage($page, ListCoupons::class, ['tableSearch' => 'OFERTA'])->assertForbidden();
    }

    public function test_sale_rounds_discount_and_preserves_original_usage_on_retry(): void
    {
        $this->inTenant(function (): void {
            $sale = $this->sale();
            $save = app(SaveCoupon::class);
            $coupon = $save->handle($this->coupon());
            $requestId = (string) Str::uuid();
            $orders = app(RecordInventoryOrder::class);
            $first = $orders->handle(['coupon_code' => ' oferta '] + $sale, $requestId);
            $this->assertSame('17.51', $first->total);
            $this->assertSame('17.51', $first->financialEntry()->sole()->amount);
            $this->assertDatabaseHas('coupon_redemptions', [
                'coupon_id' => $coupon->id, 'financial_entry_id' => $first->financial_entry_id,
                'code' => 'OFERTA', 'gross_amount' => '20.01', 'discount_amount' => '2.50', 'net_amount' => '17.51',
            ]);

            $save->handle(['code' => 'EDITADO', 'is_active' => false] + $this->coupon(), $coupon);
            $this->assertSame($first->id, $orders->handle(['coupon_code' => 'OFERTA'] + $sale, $requestId)->id);
            $this->assertDatabaseCount('coupon_redemptions', 1);
            $this->assertDatabaseCount('stock_movements', 2);
            $this->get('/painel/'.$this->tenant->slug.'/compras-e-vendas/'.$first->id)
                ->assertOk()->assertSee('OFERTA')->assertSee('17,51')->assertSee('2,50');
        });
    }

    public function test_invalid_coupons_and_failed_payments_do_not_consume_usage(): void
    {
        $this->inTenant(function (): void {
            $sale = $this->sale();
            $save = app(SaveCoupon::class);
            $orders = app(RecordInventoryOrder::class);
            $coupon = $save->handle(['max_uses' => 1, 'starts_on' => '2026-12-06', 'ends_on' => '2026-12-06'] + $this->coupon());
            $cash = PaymentMethod::query()->create(['type' => 'cash', 'name' => 'Dinheiro']);
            $this->assertInvalid(fn () => $orders->handle([
                'payment_method_id' => $cash->id, 'coupon_code' => 'OFERTA',
            ] + $sale, (string) Str::uuid()), 'data.payment_method_id');
            $this->assertDatabaseEmpty('coupon_redemptions');
            $orders->handle(['coupon_code' => 'OFERTA'] + $sale, (string) Str::uuid());
            $this->assertInvalid(fn () => $orders->handle(['coupon_code' => 'OFERTA'] + $sale, (string) Str::uuid()), 'data.coupon_code');
            $this->assertSame(1, $coupon->redemptions()->count());

            foreach ([
                ['code' => 'FUTURO', 'starts_on' => '2026-12-07'],
                ['code' => 'EXPIRADO', 'ends_on' => '2026-12-05'],
                ['code' => 'TOTAL', 'type' => 'fixed', 'discount_value' => '20.01'],
            ] as $fields) {
                $save->handle($fields + $this->coupon());
                $this->assertInvalid(fn () => $orders->handle(['coupon_code' => $fields['code']] + $sale, (string) Str::uuid()), 'data.coupon_code');
            }
        });
        $this->assertDatabaseCount('coupon_redemptions', 1);
        $this->assertDatabaseCount('inventory_orders', 2);
        $this->assertDatabaseCount('financial_entries', 2);
    }

    public function test_other_company_coupon_is_unavailable_for_payment(): void
    {
        $other = Tenant::factory()->create();
        $this->signIn($other);
        $this->inTenant(fn () => app(SaveCoupon::class)->handle($this->coupon()), $other);
        $this->actingAs($this->manager);
        $this->inTenant(function (): void {
            $sale = $this->sale();
            $this->assertInvalid(fn () => app(RecordInventoryOrder::class)->handle(['coupon_code' => 'OFERTA'] + $sale, (string) Str::uuid()), 'data.coupon_code');
        });
        $this->assertDatabaseEmpty('coupon_redemptions');
    }

    private function sale(): array
    {
        $branch = Branch::factory()->for($this->tenant)->create(['is_active' => true]);
        $pix = PaymentMethod::query()->create(['type' => 'pix', 'name' => 'Pix']);
        $supplier = Supplier::query()->create(['name' => 'Fornecedor']);
        $product = Product::query()->create(['sku' => 'ES', 'name' => 'Escova', 'price' => '20.01']);
        $expense = FinancialCategory::query()->create(['type' => 'expense', 'name' => 'Compra']);
        $income = FinancialCategory::query()->create(['type' => 'income', 'name' => 'Venda']);
        app(RecordInventoryOrder::class)->handle([
            'branch_id' => $branch->id, 'payment_method_id' => $pix->id,
            'supplier_id' => $supplier->id, 'type' => 'purchase', 'financial_category_id' => $expense->id,
            'items' => [['product_id' => $product->id, 'quantity' => 5, 'unit_price' => '2.00']],
        ], (string) Str::uuid());

        return [
            'branch_id' => $branch->id, 'payment_method_id' => $pix->id, 'type' => 'sale', 'financial_category_id' => $income->id,
            'items' => [['product_id' => $product->id, 'quantity' => 1]],
        ];
    }

    private function coupon(): array
    {
        return ['code' => 'OFERTA', 'type' => 'percentage', 'discount_value' => '12.50', 'is_active' => true];
    }

    private function assertInvalid(\Closure $call, string $field = 'data.code'): void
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

    private function url(string $suffix = ''): string
    {
        return '/painel/'.$this->tenant->slug.'/cupons'.$suffix;
    }
}
