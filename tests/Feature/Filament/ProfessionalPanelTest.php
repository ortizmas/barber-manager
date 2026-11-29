<?php

namespace Tests\Feature\Filament;

use App\Actions\Professionals\SaveProfessional;
use App\Enums\Role;
use App\Filament\Company\Resources\Professionals\Pages\CreateProfessional;
use App\Filament\Company\Resources\Professionals\Pages\EditProfessional;
use App\Filament\Company\Resources\Professionals\Pages\ListProfessionals;
use App\Models\Professional;
use App\Models\Tenant;
use App\Models\User;
use App\Support\Tenancy\TenantContext;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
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
