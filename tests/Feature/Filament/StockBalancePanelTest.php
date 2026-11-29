<?php

namespace Tests\Feature\Filament;

use App\Actions\StockMovements\RecordStockMovement;
use App\Enums\Role;
use App\Filament\Company\Pages\StockBalances;
use App\Filament\Company\Resources\StockMovements\Pages\CreateStockMovement;
use App\Models\Branch;
use App\Models\Product;
use App\Models\StockMovement;
use App\Models\Tenant;
use App\Models\User;
use App\Services\Inventory\StockBalance;
use App\Support\Tenancy\TenantContext;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class StockBalancePanelTest extends TestCase
{
    use RefreshDatabase;
    use UpdatesLivewirePage;

    private Tenant $tenant;

    private User $manager;

    private Branch $branch;

    private Product $product;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolePermissionSeeder::class);
        $this->tenant = Tenant::factory()->create();
        $this->manager = User::factory()->forTenant($this->tenant)->create()->assignRole(Role::Manager->value);
        $this->actingAs($this->manager);
        $this->branch = Branch::factory()->for($this->tenant)->create(['name' => 'Central', 'is_active' => true]);
        $this->product = $this->inTenant(fn () => Product::query()->create([
            'name' => 'Pomada local', 'sku' => 'PM-01', 'price' => '20.00',
        ]));
    }

    public function test_displays_balances_by_branch_including_zero_and_keeps_foreign_data_isolated(): void
    {
        $other = Tenant::factory()->create();
        $foreignBranch = Branch::factory()->for($other)->create(['name' => 'Unidade Externa']);
        $second = Branch::factory()->for($this->tenant)->create(['name' => 'Filial', 'is_active' => true]);

        $this->inTenant(function () use ($second): void {
            Product::query()->create(['name' => 'Escova sem estoque', 'sku' => 'ES-01', 'price' => '10.00']);
            $action = app(RecordStockMovement::class);
            $action->handle($this->data('inbound', 37), (string) Str::uuid());
            $action->handle(['branch_id' => $second->id] + $this->data('inbound', 18), (string) Str::uuid());
            $this->assertSame(37, app(StockBalance::class)->available($this->branch->id, $this->product->id));
        });

        $foreignUser = User::factory()->forTenant($other)->create()->assignRole(Role::Manager->value);
        $this->actingAs($foreignUser);
        app(TenantContext::class)->run($other, function () use ($foreignBranch): void {
            $product = Product::query()->create(['name' => 'Produto Externo', 'sku' => 'PM-01', 'price' => '20.00']);
            app(RecordStockMovement::class)->handle([
                'branch_id' => $foreignBranch->id, 'product_id' => $product->id,
            ] + $this->data('inbound', 91), (string) Str::uuid());
        });
        $this->actingAs($this->manager);

        $page = $this->get($this->url())->assertOk()->assertSee('Pomada local')->assertSee('Escova sem estoque')
            ->assertDontSee('Produto Externo')->assertDontSee('Unidade Externa');
        $this->assertMatchesRegularExpression('/>\s*37\s*</', $page->getContent());
        $this->assertMatchesRegularExpression('/>\s*0\s*</', $page->getContent());

        $sorted = $this->updatePage($page, StockBalances::class, [], 'sortTable', ['stock_quantity', 'desc'])->assertOk();
        $html = $sorted->json('components.0.effects.html');
        $this->assertMatchesRegularExpression('/Pomada local.*Escova sem estoque/s', $html);

        $result = $this->updatePage($page, StockBalances::class, ['tableFilters.branch.value' => (string) $second->id])->assertOk();
        $html = $result->json('components.0.effects.html');
        $this->assertMatchesRegularExpression('/>\s*18\s*</', $html);
        $this->assertDoesNotMatchRegularExpression('/>\s*37\s*</', $html);

        $result = $this->updatePage($page, StockBalances::class, ['tableFilters.branch.value' => (string) $foreignBranch->id])->assertOk();
        $html = $result->json('components.0.effects.html');
        $this->assertStringNotContainsString('Produto Externo', $html);
        $this->assertStringNotContainsString('Pomada local', $html);
        $this->assertDoesNotMatchRegularExpression('/>\s*91\s*</', $html);

        $this->manager->syncRoles([Role::Receptionist->value]);
        $this->get($this->url())->assertForbidden();
        $this->updatePage($page, StockBalances::class, ['tableSearch' => 'PM-01'])->assertForbidden();
    }

    public function test_rejects_a_panel_outbound_above_the_balance_and_retries_a_recorded_outbound_at_zero(): void
    {
        $second = Branch::factory()->for($this->tenant)->create(['is_active' => true]);
        $this->inTenant(function () use ($second): void {
            $action = app(RecordStockMovement::class);
            $action->handle($this->data('inbound', 5), (string) Str::uuid());
            $action->handle(['branch_id' => $second->id] + $this->data('inbound', 99), (string) Str::uuid());
        });
        $page = $this->get('/painel/'.$this->tenant->slug.'/movimentacoes-de-estoque/criar')->assertOk();
        $fields = collect($this->data('outbound', 6))->mapWithKeys(fn ($value, $key) => ['data.'.$key => $value])->all();

        $result = $this->updatePage($page, CreateStockMovement::class, $fields, 'create')->assertOk();
        $errors = json_decode($result->json('components.0.snapshot'), true, flags: JSON_THROW_ON_ERROR)['memo']['errors'];
        $this->assertSame(['Saldo insuficiente. Disponível nesta unidade: 5.'], $errors['data.quantity']);
        $this->assertDatabaseCount('stock_movements', 2);

        $this->inTenant(function (): void {
            $requestId = (string) Str::uuid();
            $action = app(RecordStockMovement::class);
            $movement = $action->handle($this->data('outbound', 5), $requestId);
            $this->assertSame(0, app(StockBalance::class)->available($this->branch->id, $this->product->id));
            $this->assertSame($movement->id, $action->handle($this->data('outbound', 5), $requestId)->id);
        });

        $this->assertDatabaseCount('stock_movements', 3);
    }

    public function test_preserves_legacy_deficits_and_lets_inbound_movements_replenish_them(): void
    {
        $this->inTenant(function (): void {
            StockMovement::query()->create($this->data('outbound', 9) + [
                'request_id' => (string) Str::uuid(), 'created_by' => $this->manager->id,
            ]);
        });

        $page = $this->get($this->url())->assertOk();
        $this->assertMatchesRegularExpression('/>\s*-9\s*</', $page->getContent());

        $this->inTenant(function (): void {
            $action = app(RecordStockMovement::class);

            try {
                $action->handle($this->data('outbound', 1), (string) Str::uuid());
                self::fail('O saldo negativo deveria bloquear a saída.');
            } catch (ValidationException $exception) {
                $this->assertArrayHasKey('data.quantity', $exception->errors());
            }

            $action->handle($this->data('inbound', 11), (string) Str::uuid());
            $this->assertSame(2, app(StockBalance::class)->available($this->branch->id, $this->product->id));
        });
        $this->assertDatabaseCount('stock_movements', 2);
    }

    private function data(string $type, int $quantity): array
    {
        return [
            'branch_id' => $this->branch->id,
            'product_id' => $this->product->id,
            'occurred_on' => '2020-01-01',
            'reason' => 'Movimento para controle do saldo',
            'type' => $type,
            'quantity' => $quantity,
        ];
    }

    private function inTenant(\Closure $callback): mixed
    {
        return app(TenantContext::class)->run($this->tenant, $callback);
    }

    private function url(): string
    {
        return '/painel/'.$this->tenant->slug.'/saldo-de-estoque';
    }
}
