<?php

namespace Tests\Feature\Filament;

use App\Actions\FinancialCategories\SaveFinancialCategory;
use App\Enums\FinancialCategoryType;
use App\Enums\Permission;
use App\Enums\Role;
use App\Filament\Company\Resources\FinancialCategories\Pages\CreateFinancialCategory;
use App\Filament\Company\Resources\FinancialCategories\Pages\EditFinancialCategory;
use App\Filament\Company\Resources\FinancialCategories\Pages\ListFinancialCategories;
use App\Models\FinancialCategory;
use App\Models\Tenant;
use App\Models\User;
use App\Support\Tenancy\TenantContext;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class FinancialCategoryPanelTest extends TestCase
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

    public function test_list_search_and_type_filter_use_the_current_company(): void
    {
        $this->signIn();
        $this->category($this->tenant, 'Entradas Operacionais', FinancialCategoryType::Income);
        $this->category($this->tenant, 'Compras Operacionais', FinancialCategoryType::Expense);
        $this->category($this->other, 'Entradas Externas', FinancialCategoryType::Income);

        $page = $this->get($this->url())->assertOk()
            ->assertSee('Entradas Operacionais')->assertSee('Compras Operacionais')->assertDontSee('Entradas Externas');

        $response = $this->updatePage($page, ListFinancialCategories::class, [
            'tableSearch' => 'Operacionais',
            'tableFilters.type.value' => FinancialCategoryType::Income->value,
        ])->assertOk();

        $response->assertSee('Entradas Operacionais')->assertDontSee('Compras Operacionais')->assertDontSee('Entradas Externas');
        $this->assertFalse(app(TenantContext::class)->has());
    }

    public function test_manager_can_create_edit_disable_and_reactivate_a_financial_category(): void
    {
        $this->signIn();
        $page = $this->get($this->url('/criar'))->assertOk();

        $this->updatePage($page, CreateFinancialCategory::class, [
            'data.name' => '  Assinaturas  ',
            'data.type' => FinancialCategoryType::Expense->value,
            'data.description' => 'Sistemas e ferramentas.',
            'data.tenant_id' => $this->other->id,
        ], 'create')->assertOk()->assertJsonStructure(['components' => [['effects' => ['redirect']]]]);

        $category = app(TenantContext::class)->run($this->tenant, fn () => FinancialCategory::query()->sole());
        $this->assertTrue($category->is_active);
        $this->assertSame('Assinaturas', $category->name);
        $this->assertSame(FinancialCategoryType::Expense, $category->type);

        $edit = $this->url('/'.$category->id.'/editar');
        $page = $this->get($edit)->assertOk();
        $this->updatePage($page, EditFinancialCategory::class, [
            'data.name' => 'Software',
            'data.is_active' => false,
            'data.tenant_id' => $this->other->id,
        ], 'save')->assertOk();

        $this->assertDatabaseHas('financial_categories', [
            'id' => $category->id,
            'tenant_id' => $this->tenant->id,
            'name' => 'Software',
            'type' => FinancialCategoryType::Expense->value,
            'description' => 'Sistemas e ferramentas.',
            'is_active' => false,
        ]);

        $page = $this->get($this->url())->assertOk();
        $this->updatePage($page, ListFinancialCategories::class, [
            'tableFilters.is_active.value' => '1',
        ])->assertOk()->assertDontSee('Software');

        $page = $this->get($edit)->assertOk();
        $this->updatePage($page, EditFinancialCategory::class, [
            'data.is_active' => true,
            'data.type' => FinancialCategoryType::Income->value,
        ], 'save')->assertOk();
        $this->assertDatabaseHas('financial_categories', [
            'id' => $category->id,
            'is_active' => true,
            'type' => FinancialCategoryType::Income->value,
        ]);
    }

    public function test_name_is_unique_per_company_and_type_even_for_inactive_categories(): void
    {
        $this->signIn();
        $this->category($this->other, 'Outros', FinancialCategoryType::Income);

        foreach (FinancialCategoryType::cases() as $type) {
            $page = $this->get($this->url('/criar'))->assertOk();
            $this->updatePage($page, CreateFinancialCategory::class, [
                'data.name' => 'Outros',
                'data.type' => $type->value,
                'data.is_active' => false,
            ], 'create')->assertOk()->assertJsonStructure(['components' => [['effects' => ['redirect']]]]);
        }

        $page = $this->get($this->url('/criar'))->assertOk();
        $response = $this->updatePage($page, CreateFinancialCategory::class, [
            'data.name' => 'Outros',
            'data.type' => FinancialCategoryType::Income->value,
        ], 'create')->assertOk();
        $this->assertArrayHasKey('data.name', $this->errors($response));

        $category = $this->category($this->tenant, 'Vendas', FinancialCategoryType::Income);
        $page = $this->get($this->url('/'.$category->id.'/editar'))->assertOk();
        $response = $this->updatePage($page, EditFinancialCategory::class, ['data.name' => 'Outros'], 'save')->assertOk();
        $this->assertArrayHasKey('data.name', $this->errors($response));
        $this->assertDatabaseHas('financial_categories', ['id' => $category->id, 'name' => 'Vendas']);
        $this->assertDatabaseCount('financial_categories', 4);
    }

    public function test_permissions_are_enforced_on_initial_and_livewire_requests(): void
    {
        $local = $this->category($this->tenant, 'Local', FinancialCategoryType::Expense);
        $foreign = $this->category($this->other, 'Externo', FinancialCategoryType::Expense);
        $this->signIn(Role::Receptionist);
        $this->get($this->url())->assertForbidden();

        $viewer = $this->signIn(null);
        $viewer->givePermissionTo(Permission::FinancialView->value);

        $this->get($this->url())->assertOk();
        $this->get($this->url('/criar'))->assertForbidden();
        $this->get($this->url('/'.$local->id.'/editar'))->assertForbidden();

        $manager = $this->signIn();
        $this->get($this->url('/'.$foreign->id.'/editar'))->assertNotFound();
        $this->get('/painel/'.$this->other->slug.'/categorias-financeiras')->assertNotFound();

        $page = $this->get($this->url('/'.$local->id.'/editar'))->assertOk();
        $manager->syncRoles([]);
        $this->updatePage($page, EditFinancialCategory::class, ['data.name' => 'Alterado'], 'save')->assertForbidden();
        $this->get($this->url())->assertForbidden();
        $this->assertDatabaseHas('financial_categories', ['id' => $local->id, 'name' => 'Local']);
    }

    public function test_backend_rejects_invalid_type_and_missing_tenant_context(): void
    {
        $this->signIn();
        $data = ['name' => 'Inválida', 'type' => 'transfer', 'is_active' => true];

        app(TenantContext::class)->run($this->tenant, function () use ($data): void {
            try {
                app(SaveFinancialCategory::class)->handle($data);
                self::fail('O backend aceitou um tipo inválido.');
            } catch (ValidationException $exception) {
                $this->assertArrayHasKey('data.type', $exception->errors());
            }
        });

        $this->assertDatabaseEmpty('financial_categories');
        $this->expectException(AuthorizationException::class);
        app(SaveFinancialCategory::class)->handle($data);
    }

    public function test_database_enforces_category_types(): void
    {
        try {
            DB::transaction(fn () => DB::table('financial_categories')->insert([
                'tenant_id' => $this->tenant->id,
                'name' => 'Inválida',
                'type' => 'transfer',
            ]));
            self::fail('O PostgreSQL aceitou um tipo inválido.');
        } catch (QueryException $exception) {
            $this->assertSame('23514', $exception->getCode());
        }

        $this->assertDatabaseEmpty('financial_categories');
    }

    private function errors(TestResponse $response): array
    {
        return json_decode($response->json('components.0.snapshot'), true, flags: JSON_THROW_ON_ERROR)['memo']['errors'];
    }

    private function category(Tenant $tenant, string $name, FinancialCategoryType $type): FinancialCategory
    {
        return app(TenantContext::class)->run($tenant, fn () => FinancialCategory::query()->create([
            'name' => $name,
            'type' => $type,
        ]));
    }

    private function signIn(?Role $role = Role::Manager): User
    {
        $user = User::factory()->forTenant($this->tenant)->create();
        if ($role !== null) {
            $user->assignRole($role->value);
        }
        $this->actingAs($user);

        return $user;
    }

    private function url(string $suffix = ''): string
    {
        return '/painel/'.$this->tenant->slug.'/categorias-financeiras'.$suffix;
    }
}
