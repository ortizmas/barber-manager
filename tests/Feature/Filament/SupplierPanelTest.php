<?php

namespace Tests\Feature\Filament;

use App\Actions\Suppliers\SaveSupplier;
use App\Enums\Role;
use App\Filament\Company\Resources\Suppliers\Pages\CreateSupplier;
use App\Filament\Company\Resources\Suppliers\Pages\EditSupplier;
use App\Filament\Company\Resources\Suppliers\Pages\ListSuppliers;
use App\Models\Supplier;
use App\Models\Tenant;
use App\Models\User;
use App\Support\Tenancy\TenantContext;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class SupplierPanelTest extends TestCase
{
    use RefreshDatabase;
    use UpdatesLivewirePage;

    private Tenant $tenant;

    private Tenant $other;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolePermissionSeeder::class);
        $this->tenant = Tenant::factory()->create();
        $this->other = Tenant::factory()->create();
    }

    public function test_manager_creates_edits_and_changes_supplier_status(): void
    {
        $this->signIn(Role::Manager);
        $form = $this->get($this->url('/criar'))->assertOk();

        $this->updatePage($form, CreateSupplier::class, [
            'data.name' => ' Distribuidora Local ',
            'data.cnpj' => '12.abc.345/01de-35',
            'data.email' => 'contato@example.com',
            'data.phone' => '+55 (11) 3333-2222',
            'data.tenant_id' => $this->other->id,
        ], 'create')->assertOk()->assertJsonStructure(['components' => [['effects' => ['redirect']]]]);

        $supplier = app(TenantContext::class)->run($this->tenant, fn () => Supplier::query()->sole());
        $this->assertSame('12ABC34501DE35', $supplier->cnpj);
        $this->assertSame('Distribuidora Local', $supplier->name);
        $this->assertSame('contato@example.com', $supplier->email);

        $page = $this->get($this->url())->assertOk()->assertSee('12.ABC.345/01DE-35');
        $result = $this->updatePage($page, ListSuppliers::class, ['tableSearch' => '12.abc.345/01de-35'])->assertOk();
        $this->assertStringContainsString('Distribuidora Local', $result->json('components.0.effects.html'));

        $edit = $this->get($this->url('/'.$supplier->id.'/editar'))->assertOk();
        $this->updatePage($edit, EditSupplier::class, [
            'data.phone' => '1133334444',
            'data.is_active' => false,
        ], 'save')->assertOk();
        $this->assertDatabaseHas('suppliers', ['id' => $supplier->id, 'phone' => '1133334444', 'is_active' => false]);

        $this->updatePage($page, ListSuppliers::class, ['tableFilters.is_active.value' => '1'])
            ->assertOk()->assertDontSee('Distribuidora Local');

        $edit = $this->get($this->url('/'.$supplier->id.'/editar'))->assertOk();
        $this->updatePage($edit, EditSupplier::class, ['data.is_active' => true, 'data.cnpj' => ''], 'save')->assertOk();
        $this->assertDatabaseHas('suppliers', ['id' => $supplier->id, 'cnpj' => null, 'is_active' => true]);
    }

    public function test_rejects_invalid_data_and_reserves_inactive_documents_per_tenant(): void
    {
        $this->signIn(Role::Manager);
        $this->supplier($this->other, 'Empresa externa', '11222333000181');
        $form = $this->get($this->url('/criar'))->assertOk();

        $invalid = $this->updatePage($form, CreateSupplier::class, [
            'data.name' => 'Distribuidora',
            'data.cnpj' => '12.ABC.345/01DE-36',
            'data.phone' => 'Telefone',
        ], 'create')->assertOk();
        $errors = json_decode($invalid->json('components.0.snapshot'), true, flags: JSON_THROW_ON_ERROR)['memo']['errors'];
        $this->assertArrayHasKey('data.cnpj', $errors);
        $this->assertArrayHasKey('data.phone', $errors);

        app(TenantContext::class)->run($this->tenant, function (): void {
            $save = app(SaveSupplier::class);
            $data = ['name' => 'Distribuidora', 'is_active' => false];
            $supplier = $save->handle(['cnpj' => '11.222.333/0001-81'] + $data);
            $this->assertSame('11222333000181', $supplier->cnpj);
            $firstWithoutCnpj = $save->handle($data);
            $this->assertNull($save->handle($data)->cnpj);

            foreach ([null, $firstWithoutCnpj] as $existing) {
                try {
                    $save->handle(['cnpj' => '11222333000181'] + $data, $existing);
                    self::fail('O CNPJ duplicado deveria ser rejeitado.');
                } catch (ValidationException $exception) {
                    $this->assertArrayHasKey('data.cnpj', $exception->errors());
                }
            }
        });

        $this->assertDatabaseCount('suppliers', 4);
    }

    public function test_isolates_records_and_rechecks_permissions_on_livewire(): void
    {
        $local = $this->supplier($this->tenant, 'Fornecedor Local');
        $foreign = $this->supplier($this->other, 'Fornecedor Externo');
        $manager = $this->signIn(Role::Manager);

        $page = $this->get($this->url())->assertOk()->assertSee('Fornecedor Local')->assertDontSee('Fornecedor Externo');
        $search = $this->updatePage($page, ListSuppliers::class, ['tableSearch' => 'Fornecedor Externo'])->assertOk();
        $this->assertStringNotContainsString($this->url('/'.$foreign->id.'/editar'), $search->json('components.0.effects.html'));
        $this->get($this->url('/'.$foreign->id.'/editar'))->assertNotFound();
        $this->get('/painel/'.$this->other->slug.'/fornecedores')->assertNotFound();

        $edit = $this->get($this->url('/'.$local->id.'/editar'))->assertOk();
        $manager->syncRoles([Role::Receptionist->value]);
        $this->updatePage($edit, EditSupplier::class, ['data.name' => 'Alterado'], 'save')->assertForbidden();
        $this->updatePage($page, ListSuppliers::class, ['tableSearch' => 'Local'])->assertForbidden();
        $this->get($this->url())->assertForbidden();
        $this->get($this->url('/criar'))->assertForbidden();
        $this->assertDatabaseHas('suppliers', ['id' => $local->id, 'name' => 'Fornecedor Local']);
    }

    public function test_action_denies_access_without_context_and_to_foreign_records(): void
    {
        $this->signIn(Role::Manager);
        $foreign = $this->supplier($this->other, 'Fornecedor Externo');
        $data = ['name' => 'Alterado', 'is_active' => true];
        $save = app(SaveSupplier::class);

        try {
            $save->handle($data);
            self::fail('O cadastro deveria exigir o contexto da empresa.');
        } catch (AuthorizationException) {
            $this->assertDatabaseCount('suppliers', 1);
        }

        $this->expectException(AuthorizationException::class);
        app(TenantContext::class)->run($this->tenant, fn () => $save->handle($data, $foreign));
    }

    private function signIn(Role $role): User
    {
        $user = User::factory()->forTenant($this->tenant)->create()->assignRole($role->value);
        $this->actingAs($user);

        return $user;
    }

    private function supplier(Tenant $tenant, string $name, ?string $cnpj = null): Supplier
    {
        return app(TenantContext::class)->run($tenant, fn () => Supplier::query()->create([
            'name' => $name, 'cnpj' => $cnpj,
        ]));
    }

    private function url(string $suffix = ''): string
    {
        return '/painel/'.$this->tenant->slug.'/fornecedores'.$suffix;
    }
}
