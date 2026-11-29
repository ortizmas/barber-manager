<?php

namespace Tests\Feature\Filament;

use App\Actions\StockMovements\RecordStockMovement;
use App\Enums\Permission;
use App\Enums\Role;
use App\Enums\StockMovementType;
use App\Filament\Company\Resources\StockMovements\Pages\CreateStockMovement;
use App\Filament\Company\Resources\StockMovements\Pages\ListStockMovements;
use App\Models\Branch;
use App\Models\Product;
use App\Models\StockMovement;
use App\Models\Supplier;
use App\Models\Tenant;
use App\Models\User;
use App\Support\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class StockMovementPanelTest extends TestCase
{
    use RefreshDatabase;
    use UpdatesLivewirePage;

    private Tenant $tenant;

    private Tenant $other;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolePermissionSeeder::class);
        $this->tenant = Tenant::factory()->create(['timezone' => 'America/Manaus']);
        $this->other = Tenant::factory()->create();
        $this->travelTo(CarbonImmutable::parse('2026-12-07 02:00:00 UTC'));
    }

    public function test_records_audited_inbound_and_outbound_movements_from_the_panel(): void
    {
        $actor = $this->signIn($this->tenant);
        $data = $this->movementData($this->tenant);
        $this->submit(['quantity' => 12, 'tenant_id' => $this->other->id, 'created_by' => 0] + $data);
        $this->submit(['type' => 'outbound', 'quantity' => 3, 'supplier_id' => null, 'reason' => 'Uso interno'] + $data);

        $this->assertDatabaseCount('stock_movements', 2);
        $this->assertDatabaseHas('stock_movements', [
            'tenant_id' => $this->tenant->id,
            'type' => StockMovementType::Inbound->value,
            'quantity' => 12,
            'created_by' => $actor->id,
            'branch_id' => $data['branch_id'],
            'product_id' => $data['product_id'],
            'supplier_id' => $data['supplier_id'],
            'occurred_on' => '2026-12-06',
        ]);
        $this->assertDatabaseHas('stock_movements', [
            'tenant_id' => $this->tenant->id,
            'type' => StockMovementType::Outbound->value,
            'quantity' => 3,
            'supplier_id' => null,
            'created_by' => $actor->id,
        ]);

        $page = $this->get($this->url())->assertOk()->assertSee('Uso interno')->assertSee('Reposicao local');
        $filtered = $this->updatePage($page, ListStockMovements::class, [
            'tableFilters.type.value' => 'outbound',
        ])->assertOk();
        $this->assertStringContainsString('Uso interno', $filtered->json('components.0.effects.html'));
        $this->assertStringNotContainsString('Reposicao local', $filtered->json('components.0.effects.html'));

        app(TenantContext::class)->run($this->tenant, fn () => Branch::query()->findOrFail($data['branch_id'])->delete());
        $this->get($this->url())->assertOk()->assertSee('Unidade '.$this->tenant->id);
    }

    public function test_retries_do_not_duplicate_and_conflicting_payload_is_rejected(): void
    {
        $this->signIn($this->tenant);
        $data = $this->movementData($this->tenant);
        $requestId = (string) Str::uuid();

        app(TenantContext::class)->run($this->tenant, function () use ($data, $requestId): void {
            $action = app(RecordStockMovement::class);
            $movement = $action->handle($data, $requestId);
            Product::query()->findOrFail($data['product_id'])->update(['is_active' => false]);
            $this->assertSame($movement->id, $action->handle(['quantity' => '2'] + $data, strtoupper($requestId))->id);
            $this->assertInvalid(fn () => $action->handle(['quantity' => 3] + $data, $requestId), 'data.reason');
            $this->assertInvalid(fn () => $action->handle($data, (string) Str::uuid()), 'data.product_id');
        });

        $this->assertDatabaseCount('stock_movements', 1);
    }

    public function test_rejects_invalid_dates_quantities_and_cross_tenant_references(): void
    {
        $this->signIn($this->tenant);
        $data = $this->movementData($this->tenant);
        $foreign = $this->movementData($this->other);

        app(TenantContext::class)->run($this->tenant, function () use ($data, $foreign): void {
            $action = app(RecordStockMovement::class);
            foreach ([
                ['quantity', 0], ['quantity', true], ['quantity', '1.5'], ['quantity', 2147483648],
                ['occurred_on', '2026-12-07'], ['occurred_on', '2026-02-30'],
                ['type', 'transfer'], ['reason', '  '],
            ] as [$field, $value]) {
                $this->assertInvalid(fn () => $action->handle([$field => $value] + $data, (string) Str::uuid()), 'data.'.$field);
            }

            $this->assertInvalid(fn () => $action->handle(['type' => 'outbound'] + $data, (string) Str::uuid()), 'data.supplier_id');

            foreach (['branch_id', 'product_id', 'supplier_id'] as $field) {
                $this->assertInvalid(fn () => $action->handle([$field => $foreign[$field]] + $data, (string) Str::uuid()), 'data.'.$field);
            }

            Supplier::query()->findOrFail($data['supplier_id'])->update(['is_active' => false]);
            $this->assertInvalid(fn () => $action->handle($data, (string) Str::uuid()), 'data.supplier_id');
            $movement = $action->handle(['supplier_id' => null] + $data, (string) Str::uuid());

            foreach ([
                ['product_id', $foreign['product_id'], '23503'],
                ['branch_id', $foreign['branch_id'], '23503'],
                ['supplier_id', $foreign['supplier_id'], '23503'],
                ['quantity', 0, '23514'],
            ] as [$field, $value, $sqlState]) {
                try {
                    DB::transaction(fn () => DB::table('stock_movements')->where('id', $movement->id)->update([$field => $value]));
                    self::fail('O PostgreSQL aceitou uma movimentação inválida.');
                } catch (QueryException $exception) {
                    $this->assertSame($sqlState, $exception->getCode());
                }
            }
        });

        $this->assertDatabaseCount('stock_movements', 1);
    }

    public function test_permissions_and_tenant_scope_are_enforced_during_livewire_requests(): void
    {
        $this->signIn($this->other);
        $this->record($this->other, ['reason' => 'Movimento externo'] + $this->movementData($this->other));
        $manager = $this->signIn($this->tenant);
        $data = $this->movementData($this->tenant);
        $this->record($this->tenant, $data);

        $page = $this->get($this->url())->assertOk()->assertSee('Reposicao local')->assertDontSee('Movimento externo');
        $search = $this->updatePage($page, ListStockMovements::class, ['tableSearch' => 'externo'])->assertOk();
        $this->assertStringNotContainsString('Movimento externo', $search->json('components.0.effects.html'));
        $this->get('/painel/'.$this->other->slug.'/movimentacoes-de-estoque')->assertNotFound();

        $create = $this->get($this->url('/criar'))->assertOk();
        $manager->syncRoles([]);
        $manager->givePermissionTo(Permission::StockView->value);
        $this->get($this->url())->assertOk();
        $this->get($this->url('/criar'))->assertForbidden();
        $this->updatePage($create, CreateStockMovement::class, ['data.reason' => 'Sem permissão'], 'create')->assertForbidden();

        $manager->revokePermissionTo(Permission::StockView->value);
        $this->updatePage($page, ListStockMovements::class, ['tableSearch' => 'local'])->assertForbidden();
        $this->assertDatabaseCount('stock_movements', 2);
    }

    private function submit(array $data): void
    {
        $page = $this->get($this->url('/criar'))->assertOk();
        $updates = collect($data)->mapWithKeys(fn ($value, $field) => ['data.'.$field => $value])->all();
        $result = $this->updatePage($page, CreateStockMovement::class, $updates, 'create')->assertOk();
        $errors = json_decode($result->json('components.0.snapshot'), true, flags: JSON_THROW_ON_ERROR)['memo']['errors'];
        $this->assertEmpty($errors, json_encode($errors));
        $result->assertJsonStructure(['components' => [['effects' => ['redirect']]]]);
    }

    private function record(Tenant $tenant, array $data): StockMovement
    {
        return app(TenantContext::class)->run($tenant, fn () => app(RecordStockMovement::class)->handle($data, (string) Str::uuid()));
    }

    private function assertInvalid(\Closure $call, string $field): void
    {
        try {
            $call();
            self::fail('O campo deveria ser rejeitado.');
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

    private function movementData(Tenant $tenant): array
    {
        return app(TenantContext::class)->run($tenant, fn () => [
            'branch_id' => Branch::factory()->for($tenant)->create(['name' => 'Unidade '.$tenant->id, 'is_active' => true])->id,
            'product_id' => Product::query()->create(['name' => 'Pomada', 'sku' => 'PM-01', 'price' => '9.00'])->id,
            'supplier_id' => Supplier::query()->create(['name' => 'Distribuidora'])->id,
            'quantity' => 2,
            'type' => 'inbound',
            'occurred_on' => '2026-12-06',
            'reason' => 'Reposicao local',
        ]);
    }

    private function url(string $suffix = ''): string
    {
        return '/painel/'.$this->tenant->slug.'/movimentacoes-de-estoque'.$suffix;
    }
}
