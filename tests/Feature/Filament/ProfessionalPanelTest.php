<?php

namespace Tests\Feature\Filament;

use App\Actions\Professionals\SaveProfessional;
use App\Enums\Permission;
use App\Enums\Role;
use App\Filament\Company\Resources\Professionals\Pages\CreateProfessional;
use App\Filament\Company\Resources\Professionals\Pages\EditProfessional;
use App\Filament\Company\Resources\Professionals\Pages\ListProfessionals;
use App\Models\Professional;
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

class ProfessionalPanelTest extends TestCase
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

    public function test_professional_list_and_search_are_scoped_on_get_and_livewire(): void
    {
        $this->signIn(Role::Receptionist);
        $this->professional($this->tenant, 'Profissional Local');
        $this->professional($this->other, 'Profissional Externo');

        $page = $this->get($this->url())->assertOk()->assertSee('Profissional Local')->assertDontSee('Profissional Externo');
        $this->updatePage($page, ListProfessionals::class, ['tableSearch' => 'Profissional'])
            ->assertOk()
            ->assertSee('Profissional Local')
            ->assertDontSee('Profissional Externo');

        $this->assertFalse(app(TenantContext::class)->has());
    }

    public function test_manager_can_create_edit_and_change_professional_status(): void
    {
        $this->signIn(Role::Manager);
        $page = $this->get($this->url('/criar'))->assertOk();

        $this->updatePage($page, CreateProfessional::class, [
            'data.name' => 'Ana Profissional',
            'data.phone' => '(11) 99999-0000',
            'data.email' => 'ana@example.com',
            'data.tenant_id' => $this->other->id,
        ], 'create')->assertOk()->assertJsonStructure(['components' => [['effects' => ['redirect']]]]);

        $professional = app(TenantContext::class)->run($this->tenant, fn () => Professional::query()->sole());
        $page = $this->get($this->url('/'.$professional->id.'/editar'))->assertOk()->assertSee('Ana Profissional');

        $this->updatePage($page, EditProfessional::class, [
            'data.name' => 'Ana Atualizada',
            'data.is_active' => false,
            'data.tenant_id' => $this->other->id,
        ], 'save')->assertOk();

        $this->assertDatabaseHas('professionals', [
            'id' => $professional->id,
            'tenant_id' => $this->tenant->id,
            'name' => 'Ana Atualizada',
            'phone' => '(11) 99999-0000',
            'email' => 'ana@example.com',
            'is_active' => false,
        ]);

        $this->updatePage($this->get($this->url())->assertOk(), ListProfessionals::class, [
            'tableFilters.is_active.value' => '1',
        ])->assertOk()->assertDontSee('Ana Atualizada');

        $page = $this->get($this->url('/'.$professional->id.'/editar'))->assertOk();
        $this->updatePage($page, EditProfessional::class, ['data.is_active' => true], 'save')->assertOk();
        $this->assertDatabaseHas('professionals', ['id' => $professional->id, 'is_active' => true]);
    }

    public function test_access_requires_permissions_and_records_from_the_current_company(): void
    {
        $local = $this->professional($this->tenant, 'Local');
        $foreign = $this->professional($this->other, 'Externo');
        $this->signIn(Role::Receptionist);

        $this->get($this->url())->assertOk();
        $this->get($this->url('/criar'))->assertForbidden();
        $this->get($this->url('/'.$local->id.'/editar'))->assertForbidden();

        $manager = $this->signIn(Role::Manager);
        $this->get($this->url('/'.$foreign->id.'/editar'))->assertNotFound();
        $this->get('/painel/'.$this->other->slug.'/profissionais')->assertNotFound();

        $page = $this->get($this->url())->assertOk();
        $editPage = $this->get($this->url('/'.$local->id.'/editar'))->assertOk();
        $manager->syncRoles([]);
        $this->updatePage($editPage, EditProfessional::class, ['data.name' => 'Alterado'], 'save')->assertForbidden();
        $this->assertDatabaseHas('professionals', ['id' => $local->id, 'name' => 'Local']);
        $this->updatePage($page, ListProfessionals::class, ['tableSearch' => 'Local'])->assertForbidden();
        $this->get($this->url())->assertForbidden();
    }

    public function test_invalid_contact_data_and_missing_context_prevent_writes(): void
    {
        $this->signIn(Role::Manager);
        $page = $this->get($this->url('/criar'))->assertOk();

        $response = $this->updatePage($page, CreateProfessional::class, [
            'data.name' => '',
            'data.email' => 'inválido',
            'data.phone' => 'abc',
        ], 'create')->assertOk();

        $errors = json_decode($response->json('components.0.snapshot'), true, flags: JSON_THROW_ON_ERROR)['memo']['errors'];
        $this->assertArrayHasKey('data.name', $errors);
        $this->assertArrayHasKey('data.email', $errors);

        $response = $this->updatePage($page, CreateProfessional::class, [
            'data.name' => 'Profissional',
            'data.phone' => 'abc',
        ], 'create')->assertOk();
        $errors = json_decode($response->json('components.0.snapshot'), true, flags: JSON_THROW_ON_ERROR)['memo']['errors'];
        $this->assertArrayHasKey('data.phone', $errors);
        $this->assertDatabaseEmpty('professionals');

        $this->expectException(AuthorizationException::class);
        app(SaveProfessional::class)->handle(['name' => 'Profissional', 'is_active' => true]);
    }

    public function test_save_rejects_a_record_loaded_from_another_company(): void
    {
        $this->signIn(Role::Manager);
        $foreign = $this->professional($this->other, 'Externo');

        $this->expectException(AuthorizationException::class);

        app(TenantContext::class)->run($this->tenant, fn () => app(SaveProfessional::class)
            ->handle(['name' => 'Alterado', 'is_active' => true], $foreign));
    }

    public function test_manager_can_assign_replace_and_remove_services(): void
    {
        $this->signIn(Role::Manager);
        $cut = $this->service($this->tenant, 'Corte');
        $beard = $this->service($this->tenant, 'Barba', isActive: false);
        $this->service($this->other, 'Serviço externo');
        $page = $this->get($this->url('/criar'))->assertOk();
        $this->updatePage($page, CreateProfessional::class, [], 'callSchemaComponentMethod', [
            'form.service_ids', 'getOptionsForJs',
        ])->assertOk()->assertJsonPath('components.0.effects.returns.0.0.label', 'Corte')
            ->assertJsonPath('components.0.effects.returns.0.1.label', 'Barba (inativo)')
            ->assertJsonCount(2, 'components.0.effects.returns.0');
        $this->updatePage($page, CreateProfessional::class, [], 'callSchemaComponentMethod', [
            'form.service_ids', 'getSearchResultsForJs', ['cor'],
        ])->assertOk()->assertJsonPath('components.0.effects.returns.0.0.label', 'Corte')
            ->assertJsonCount(1, 'components.0.effects.returns.0');

        $this->updatePage($page, CreateProfessional::class, [
            'data.name' => 'Ana',
            'data.service_ids' => [$cut->id, $beard->id],
        ], 'create')->assertOk()->assertJsonStructure(['components' => [['effects' => ['redirect']]]]);

        $context = app(TenantContext::class);
        $professional = $context->run($this->tenant, fn () => Professional::query()->sole());
        $this->assertDatabaseHas('professional_service', [
            'tenant_id' => $this->tenant->id,
            'professional_id' => $professional->id,
            'service_id' => $cut->id,
        ]);
        $this->assertDatabaseCount('professional_service', 2);
        $this->assertSame($professional->id, $context->run($this->tenant, fn () => $beard->professionals()->sole()->id));

        $context->run($this->tenant, fn () => app(SaveProfessional::class)
            ->handle(['name' => 'Ana', 'is_active' => true], $professional));
        $this->assertDatabaseCount('professional_service', 2);

        $url = $this->url('/'.$professional->id.'/editar');
        $page = $this->get($url)->assertOk()->assertSee('Barba (inativo)');
        $this->updatePage($page, EditProfessional::class, ['data.service_ids' => [$beard->id]], 'save')->assertOk();
        $this->assertDatabaseMissing('professional_service', [
            'professional_id' => $professional->id,
            'service_id' => $cut->id,
        ]);
        $this->assertDatabaseCount('professional_service', 1);

        $page = $this->get($url)->assertOk();
        $this->updatePage($page, EditProfessional::class, ['data.service_ids' => []], 'save')->assertOk();
        $this->assertDatabaseEmpty('professional_service');
    }

    public function test_foreign_or_unknown_service_ids_leave_existing_data_intact(): void
    {
        $this->signIn(Role::Manager);
        $professional = $this->professional($this->tenant, 'Local');
        $cut = $this->service($this->tenant, 'Corte');
        $foreign = $this->service($this->other, 'Externo');
        $url = $this->url('/'.$professional->id.'/editar');
        $page = $this->get($url)->assertOk();

        $this->updatePage($page, EditProfessional::class, [
            'data.service_ids' => [$cut->id],
        ], 'save')->assertOk();
        $this->assertDatabaseHas('professional_service', [
            'professional_id' => $professional->id,
            'service_id' => $cut->id,
        ]);

        foreach ([$foreign->id, $foreign->id + 1] as $invalidId) {
            $page = $this->get($url)->assertOk();
            $response = $this->updatePage($page, EditProfessional::class, [
                'data.name' => 'Alterado',
                'data.service_ids' => [$cut->id, $invalidId],
            ], 'save')->assertOk();

            $errors = json_decode($response->json('components.0.snapshot'), true, flags: JSON_THROW_ON_ERROR)['memo']['errors'];
            $this->assertNotEmpty(array_filter(array_keys($errors), fn (string $key): bool => $key === 'data.service_ids' || str_starts_with($key, 'data.service_ids.')));
            $this->assertDatabaseHas('professionals', ['id' => $professional->id, 'name' => 'Local']);
            $this->assertDatabaseCount('professional_service', 1);
        }
    }

    public function test_assigning_services_requires_service_read_permission(): void
    {
        $user = $this->signIn(Role::Manager);
        $user->syncRoles([]);
        $user->givePermissionTo(Permission::ProfessionalsView->value, Permission::ProfessionalsManage->value);
        $professional = $this->professional($this->tenant, 'Local');
        $service = $this->service($this->tenant, 'Corte');

        $this->get($this->url('/'.$professional->id.'/editar'))
            ->assertOk()->assertDontSee('Serviços oferecidos');

        $this->expectException(AuthorizationException::class);

        app(TenantContext::class)->run($this->tenant, fn () => app(SaveProfessional::class)
            ->handle(['name' => 'Local', 'is_active' => true, 'service_ids' => [$service->id]], $professional));
    }

    public function test_database_rejects_cross_company_and_duplicate_links(): void
    {
        $professional = $this->professional($this->tenant, 'Local');
        $localService = $this->service($this->tenant, 'Corte');
        $foreignService = $this->service($this->other, 'Corte');
        $link = [
            'tenant_id' => $this->tenant->id,
            'professional_id' => $professional->id,
            'service_id' => $localService->id,
        ];

        DB::table('professional_service')->insert($link);

        foreach ([
            [array_replace($link, ['service_id' => $foreignService->id]), '23503'],
            [array_replace($link, ['tenant_id' => $this->other->id, 'service_id' => $foreignService->id]), '23503'],
            [$link, '23505'],
        ] as [$invalidLink, $expectedCode]) {
            try {
                DB::transaction(fn () => DB::table('professional_service')->insert($invalidLink));
                self::fail('O PostgreSQL aceitou um vínculo inválido.');
            } catch (QueryException $exception) {
                $this->assertSame($expectedCode, $exception->getCode());
            }
        }

        $this->assertDatabaseCount('professional_service', 1);
    }

    private function service(Tenant $tenant, string $name, bool $isActive = true): Service
    {
        return app(TenantContext::class)->run($tenant, fn () => Service::query()->create([
            'service_category_id' => ServiceCategory::query()->firstOrCreate(['name' => 'Serviços'])->id,
            'name' => $name,
            'price' => '25.00',
            'duration_minutes' => 30,
            'is_active' => $isActive,
        ]));
    }

    private function signIn(Role $role): User
    {
        $user = User::factory()->forTenant($this->tenant)->create();
        $user->assignRole($role->value);
        $this->actingAs($user);

        return $user;
    }

    private function professional(Tenant $tenant, string $name): Professional
    {
        return app(TenantContext::class)->run($tenant, fn () => Professional::query()->create(['name' => $name]));
    }

    private function url(string $suffix = ''): string
    {
        return '/painel/'.$this->tenant->slug.'/profissionais'.$suffix;
    }
}
