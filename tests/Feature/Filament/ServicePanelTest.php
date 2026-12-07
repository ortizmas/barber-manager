<?php

namespace Tests\Feature\Filament;

use App\Actions\Services\SaveService;
use App\Enums\Role;
use App\Filament\Company\Resources\Services\Pages\CreateService;
use App\Filament\Company\Resources\Services\Pages\EditService;
use App\Filament\Company\Resources\Services\Pages\ListServices;
use App\Models\Service;
use App\Models\ServiceCategory;
use App\Models\Tenant;
use App\Models\User;
use App\Support\Tenancy\TenantContext;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class ServicePanelTest extends TestCase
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

    public function test_service_list_and_search_are_scoped_on_get_and_livewire(): void
    {
        $this->signIn(Role::Receptionist);
        $this->service($this->tenant, 'Serviço Local');
        $this->service($this->other, 'Serviço Externo');

        $page = $this->get($this->url())->assertOk()->assertSee('Serviço Local')->assertDontSee('Serviço Externo');
        $response = $this->updatePage($page, ListServices::class, ['tableSearch' => 'Serviço'])->assertOk();
        $html = $response->json('components.0.effects.html');
        $this->assertStringContainsString('Serviço Local', $html);
        $this->assertStringNotContainsString('Serviço Externo', $html);

        $this->assertFalse(app(TenantContext::class)->has());
    }

    public function test_category_selects_offer_local_options_before_typing_and_search_beyond_the_first_page(): void
    {
        $this->signIn(Role::Manager);
        for ($index = 1; $index <= 50; $index++) {
            $this->category($this->tenant, sprintf('Categoria local %02d', $index));
        }
        $this->category($this->tenant, 'Especial');
        $this->category($this->other, 'Especial externa');

        $list = $this->get($this->url())->assertOk();
        $this->updatePage($list, ListServices::class, [], 'callSchemaComponentMethod', [
            'tableFiltersForm.service_category_id.value', 'getOptionsForJs',
        ])->assertOk()
            ->assertJsonCount(50, 'components.0.effects.returns.0')
            ->assertJsonPath('components.0.effects.returns.0.0.label', 'Categoria local 01');

        $page = $this->get($this->url('/criar'))->assertOk();

        $this->updatePage($page, CreateService::class, [], 'callSchemaComponentMethod', [
            'form.service_category_id', 'getOptionsForJs',
        ])->assertOk()
            ->assertJsonCount(50, 'components.0.effects.returns.0')
            ->assertJsonPath('components.0.effects.returns.0.0.label', 'Categoria local 01');

        $this->updatePage($page, CreateService::class, [], 'callSchemaComponentMethod', [
            'form.service_category_id', 'getSearchResultsForJs', ['Especial'],
        ])->assertOk()
            ->assertJsonCount(1, 'components.0.effects.returns.0')
            ->assertJsonPath('components.0.effects.returns.0.0.label', 'Especial');
    }

    public function test_manager_can_create_edit_and_change_service_status(): void
    {
        $this->signIn(Role::Manager);
        $category = $this->category($this->tenant, 'Cortes');
        $otherCategory = $this->category($this->tenant, 'Barba');
        $page = $this->get($this->url('/criar'))->assertOk();

        $this->updatePage($page, CreateService::class, [
            'data.name' => 'Corte Clássico',
            'data.service_category_id' => $category->id,
            'data.price' => '39,90',
            'data.duration_minutes' => 30,
            'data.description' => 'Serviços de corte.',
            'data.tenant_id' => $this->other->id,
        ], 'create')->assertOk()->assertJsonStructure(['components' => [['effects' => ['redirect']]]]);

        $service = app(TenantContext::class)->run($this->tenant, fn () => Service::query()->sole());
        $this->assertTrue($service->is_active);
        $this->assertSame('39.90', $service->price);
        $page = $this->get($this->url('/'.$service->id.'/editar'))->assertOk()->assertSee('Corte Clássico');

        $this->updatePage($page, EditService::class, [
            'data.name' => 'Cortes Tradicionais',
            'data.service_category_id' => $otherCategory->id,
            'data.is_active' => false,
            'data.tenant_id' => $this->other->id,
        ], 'save')->assertOk();

        $this->assertDatabaseHas('services', [
            'id' => $service->id,
            'tenant_id' => $this->tenant->id,
            'name' => 'Cortes Tradicionais',
            'description' => 'Serviços de corte.',
            'service_category_id' => $otherCategory->id,
            'price' => '39.90',
            'duration_minutes' => 30,
            'is_active' => false,
        ]);

        $this->updatePage($this->get($this->url())->assertOk(), ListServices::class, [
            'tableFilters.is_active.value' => '1',
        ])->assertOk()->assertDontSee('Cortes Tradicionais');

        $page = $this->get($this->url())->assertOk();
        $this->updatePage($page, ListServices::class, [
            'tableFilters.service_category_id.value' => (string) $category->id,
        ])->assertOk()->assertDontSee('Cortes Tradicionais');

        $page = $this->get($this->url('/'.$service->id.'/editar'))->assertOk();
        $this->updatePage($page, EditService::class, ['data.is_active' => true], 'save')->assertOk();
        $this->assertDatabaseHas('services', ['id' => $service->id, 'is_active' => true]);
    }

    public function test_access_requires_permissions_and_records_from_the_current_company(): void
    {
        $local = $this->service($this->tenant, 'Local');
        $foreign = $this->service($this->other, 'Externo');
        $this->signIn(Role::Receptionist);

        $this->get($this->url())->assertOk();
        $this->get($this->url('/criar'))->assertForbidden();
        $this->get($this->url('/'.$local->id.'/editar'))->assertForbidden();

        $manager = $this->signIn(Role::Manager);
        $this->get($this->url('/'.$foreign->id.'/editar'))->assertNotFound();
        $this->get('/painel/'.$this->other->slug.'/servicos')->assertNotFound();

        $page = $this->get($this->url())->assertOk();
        $editPage = $this->get($this->url('/'.$local->id.'/editar'))->assertOk();
        $manager->syncRoles([]);
        $this->updatePage($editPage, EditService::class, ['data.name' => 'Alterado'], 'save')->assertForbidden();
        $this->assertDatabaseHas('services', ['id' => $local->id, 'name' => 'Local']);
        $this->updatePage($page, ListServices::class, ['tableSearch' => 'Local'])->assertForbidden();
        $this->get($this->url())->assertForbidden();
    }

    public function test_invalid_price_duration_and_foreign_category_are_rejected(): void
    {
        $this->signIn(Role::Manager);
        $foreignCategory = $this->category($this->other, 'Externa');
        $page = $this->get($this->url('/criar'))->assertOk();

        $response = $this->updatePage($page, CreateService::class, [
            'data.name' => 'Corte',
            'data.service_category_id' => $foreignCategory->id,
            'data.price' => '19,999',
            'data.duration_minutes' => 30,
        ], 'create')->assertOk();
        $errors = json_decode($response->json('components.0.snapshot'), true, flags: JSON_THROW_ON_ERROR)['memo']['errors'];
        $this->assertArrayHasKey('data.service_category_id', $errors);

        $category = $this->category($this->tenant, 'Cortes');
        $response = $this->updatePage($page, CreateService::class, [
            'data.name' => 'Corte',
            'data.service_category_id' => $category->id,
            'data.price' => '19,999',
            'data.duration_minutes' => 30,
        ], 'create')->assertOk();
        $errors = json_decode($response->json('components.0.snapshot'), true, flags: JSON_THROW_ON_ERROR)['memo']['errors'];
        $this->assertArrayHasKey('data.price', $errors);

        $response = $this->updatePage($page, CreateService::class, [
            'data.name' => 'Corte',
            'data.service_category_id' => $category->id,
            'data.price' => '19,99',
            'data.duration_minutes' => 0,
        ], 'create')->assertOk();
        $errors = json_decode($response->json('components.0.snapshot'), true, flags: JSON_THROW_ON_ERROR)['memo']['errors'];
        $this->assertArrayHasKey('data.duration_minutes', $errors);
        $this->assertDatabaseEmpty('services');
    }

    public function test_service_name_is_unique_in_each_company(): void
    {
        $this->signIn(Role::Manager);
        $this->service($this->other, 'Corte');
        $category = $this->category($this->tenant, 'Cortes');
        $data = [
            'data.name' => 'Corte',
            'data.service_category_id' => $category->id,
            'data.price' => '0',
            'data.duration_minutes' => 30,
        ];

        $page = $this->get($this->url('/criar'))->assertOk();
        $this->updatePage($page, CreateService::class, $data, 'create')
            ->assertOk()->assertJsonStructure(['components' => [['effects' => ['redirect']]]]);

        $page = $this->get($this->url('/criar'))->assertOk();
        $response = $this->updatePage($page, CreateService::class, $data, 'create')->assertOk();
        $errors = json_decode($response->json('components.0.snapshot'), true, flags: JSON_THROW_ON_ERROR)['memo']['errors'];
        $this->assertArrayHasKey('data.name', $errors);
        $this->assertDatabaseCount('services', 2);
    }

    public function test_database_rejects_a_category_from_another_company(): void
    {
        $service = $this->service($this->tenant, 'Corte');
        $foreignCategory = $this->category($this->other, 'Externa');

        try {
            DB::transaction(fn () => DB::table('services')->where('id', $service->id)
                ->update(['service_category_id' => $foreignCategory->id]));
            self::fail('O PostgreSQL aceitou uma categoria de outra empresa.');
        } catch (QueryException $exception) {
            $this->assertSame('23503', $exception->getCode());
        }

        $this->assertDatabaseHas('services', ['id' => $service->id, 'service_category_id' => $service->service_category_id]);
    }

    public function test_save_rejects_a_record_loaded_from_another_company(): void
    {
        $this->signIn(Role::Manager);
        $foreign = $this->service($this->other, 'Externo');

        $this->expectException(AuthorizationException::class);

        app(TenantContext::class)->run($this->tenant, fn () => app(SaveService::class)->handle([], $foreign));
    }

    public function test_save_requires_tenant_context(): void
    {
        $this->signIn(Role::Manager);

        $this->expectException(AuthorizationException::class);

        app(SaveService::class)->handle([]);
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

    private function service(Tenant $tenant, string $name): Service
    {
        $category = $this->category($tenant, $name);

        return app(TenantContext::class)->run($tenant, fn () => Service::query()->create([
            'service_category_id' => $category->id,
            'name' => $name,
            'price' => '25.00',
            'duration_minutes' => 30,
        ]));
    }

    private function url(string $suffix = ''): string
    {
        return '/painel/'.$this->tenant->slug.'/servicos'.$suffix;
    }
}
