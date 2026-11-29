<?php

namespace Tests\Feature\Filament;

use App\Actions\ServiceCategories\SaveServiceCategory;
use App\Enums\Role;
use App\Filament\Company\Resources\ServiceCategories\Pages\CreateServiceCategory;
use App\Filament\Company\Resources\ServiceCategories\Pages\EditServiceCategory;
use App\Filament\Company\Resources\ServiceCategories\Pages\ListServiceCategories;
use App\Models\ServiceCategory;
use App\Models\Tenant;
use App\Models\User;
use App\Support\Tenancy\TenantContext;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ServiceCategoryPanelTest extends TestCase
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

    public function test_category_list_and_search_are_scoped_on_get_and_livewire(): void
    {
        $this->signIn(Role::Receptionist);
        $this->category($this->tenant, 'Profissional Local');
        $this->category($this->other, 'Profissional Externo');

        $page = $this->get($this->url())->assertOk()->assertSee('Profissional Local')->assertDontSee('Profissional Externo');
        $this->updatePage($page, ListServiceCategories::class, ['tableSearch' => 'Profissional'])
            ->assertOk()
            ->assertSee('Profissional Local')
            ->assertDontSee('Profissional Externo');

        $this->assertFalse(app(TenantContext::class)->has());
    }

    public function test_manager_can_create_edit_and_change_category_status(): void
    {
        $this->signIn(Role::Manager);
        $page = $this->get($this->url('/criar'))->assertOk();

        $this->updatePage($page, CreateServiceCategory::class, [
            'data.name' => 'Ana Profissional',
            'data.description' => 'Serviços de corte.',
            'data.tenant_id' => $this->other->id,
        ], 'create')->assertOk()->assertJsonStructure(['components' => [['effects' => ['redirect']]]]);

        $category = app(TenantContext::class)->run($this->tenant, fn () => ServiceCategory::query()->sole());
        $page = $this->get($this->url('/'.$category->id.'/editar'))->assertOk()->assertSee('Ana Profissional');

        $this->updatePage($page, EditServiceCategory::class, [
            'data.name' => 'Cortes Tradicionais',
            'data.is_active' => false,
            'data.tenant_id' => $this->other->id,
        ], 'save')->assertOk();

        $this->assertDatabaseHas('service_categories', [
            'id' => $category->id,
            'tenant_id' => $this->tenant->id,
            'name' => 'Cortes Tradicionais',
            'description' => 'Serviços de corte.',
            'is_active' => false,
        ]);

        $this->updatePage($this->get($this->url())->assertOk(), ListServiceCategories::class, [
            'tableFilters.is_active.value' => '1',
        ])->assertOk()->assertDontSee('Cortes Tradicionais');

        $page = $this->get($this->url('/'.$category->id.'/editar'))->assertOk();
        $this->updatePage($page, EditServiceCategory::class, ['data.is_active' => true], 'save')->assertOk();
        $this->assertDatabaseHas('service_categories', ['id' => $category->id, 'is_active' => true]);
    }

    public function test_access_requires_permissions_and_records_from_the_current_company(): void
    {
        $local = $this->category($this->tenant, 'Local');
        $foreign = $this->category($this->other, 'Externo');
        $this->signIn(Role::Receptionist);

        $this->get($this->url())->assertOk();
        $this->get($this->url('/criar'))->assertForbidden();
        $this->get($this->url('/'.$local->id.'/editar'))->assertForbidden();

        $manager = $this->signIn(Role::Manager);
        $this->get($this->url('/'.$foreign->id.'/editar'))->assertNotFound();
        $this->get('/painel/'.$this->other->slug.'/categorias-de-servicos')->assertNotFound();

        $page = $this->get($this->url())->assertOk();
        $editPage = $this->get($this->url('/'.$local->id.'/editar'))->assertOk();
        $manager->syncRoles([]);
        $this->updatePage($editPage, EditServiceCategory::class, ['data.name' => 'Alterado'], 'save')->assertForbidden();
        $this->assertDatabaseHas('service_categories', ['id' => $local->id, 'name' => 'Local']);
        $this->updatePage($page, ListServiceCategories::class, ['tableSearch' => 'Local'])->assertForbidden();
        $this->get($this->url())->assertForbidden();
    }

    public function test_name_is_unique_within_each_company_including_inactive_categories(): void
    {
        $this->signIn(Role::Manager);
        $this->category($this->other, 'Cortes');
        $page = $this->get($this->url('/criar'))->assertOk();

        $this->updatePage($page, CreateServiceCategory::class, [
            'data.name' => '  Cortes  ',
        ], 'create')->assertOk()->assertJsonStructure(['components' => [['effects' => ['redirect']]]]);

        $category = app(TenantContext::class)->run($this->tenant, fn () => ServiceCategory::query()->sole());
        $this->assertSame('Cortes', $category->name);
        $this->assertNull($category->description);
        $page = $this->get($this->url('/'.$category->id.'/editar'))->assertOk();
        $this->updatePage($page, EditServiceCategory::class, ['data.is_active' => false], 'save')->assertOk();
        $this->assertDatabaseHas('service_categories', ['id' => $category->id, 'is_active' => false]);

        $page = $this->get($this->url('/criar'))->assertOk();
        $response = $this->updatePage($page, CreateServiceCategory::class, ['data.name' => 'Cortes'], 'create')->assertOk();
        $errors = json_decode($response->json('components.0.snapshot'), true, flags: JSON_THROW_ON_ERROR)['memo']['errors'];
        $this->assertArrayHasKey('data.name', $errors);

        $otherCategory = $this->category($this->tenant, 'Barba');
        $page = $this->get($this->url('/'.$otherCategory->id.'/editar'))->assertOk();
        $response = $this->updatePage($page, EditServiceCategory::class, ['data.name' => 'Cortes'], 'save')->assertOk();
        $errors = json_decode($response->json('components.0.snapshot'), true, flags: JSON_THROW_ON_ERROR)['memo']['errors'];
        $this->assertArrayHasKey('data.name', $errors);
        $this->assertDatabaseHas('service_categories', ['id' => $otherCategory->id, 'name' => 'Barba']);
        $this->assertDatabaseCount('service_categories', 3);
    }

    public function test_invalid_data_and_missing_context_prevent_writes(): void
    {
        $this->signIn(Role::Manager);
        $page = $this->get($this->url('/criar'))->assertOk();

        $response = $this->updatePage($page, CreateServiceCategory::class, [
            'data.name' => '  ',
            'data.description' => str_repeat('a', 501),
        ], 'create')->assertOk();

        $errors = json_decode($response->json('components.0.snapshot'), true, flags: JSON_THROW_ON_ERROR)['memo']['errors'];
        $this->assertArrayHasKey('data.name', $errors);
        $this->assertArrayHasKey('data.description', $errors);
        $this->assertDatabaseEmpty('service_categories');

        $this->expectException(AuthorizationException::class);
        app(SaveServiceCategory::class)->handle(['name' => 'Categoria', 'is_active' => true]);
    }

    public function test_save_rejects_a_record_loaded_from_another_company(): void
    {
        $this->signIn(Role::Manager);
        $foreign = $this->category($this->other, 'Externo');

        $this->expectException(AuthorizationException::class);

        app(TenantContext::class)->run($this->tenant, fn () => app(SaveServiceCategory::class)
            ->handle(['name' => 'Alterado', 'is_active' => true], $foreign));
    }

    private function signIn(Role $role): User
    {
        $user = User::factory()->forTenant($this->tenant)->create();
        $user->assignRole($role->value);
        $this->actingAs($user);

        return $user;
    }

    private function category(Tenant $tenant, string $name): ServiceCategory
    {
        return app(TenantContext::class)->run($tenant, fn () => ServiceCategory::query()->create(['name' => $name]));
    }

    private function url(string $suffix = ''): string
    {
        return '/painel/'.$this->tenant->slug.'/categorias-de-servicos'.$suffix;
    }
}
