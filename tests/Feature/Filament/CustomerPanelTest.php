<?php

namespace Tests\Feature\Filament;

use App\Actions\Customers\SaveCustomer;
use App\Enums\Role;
use App\Filament\Company\Resources\Customers\Pages\CreateCustomer;
use App\Filament\Company\Resources\Customers\Pages\EditCustomer;
use App\Filament\Company\Resources\Customers\Pages\ListCustomers;
use App\Models\Customer;
use App\Models\Tenant;
use App\Models\User;
use App\Support\Tenancy\TenantContext;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CustomerPanelTest extends TestCase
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

    public function test_customer_list_and_search_are_scoped_on_get_and_livewire(): void
    {
        $this->signIn(Role::Barber);
        $this->customer($this->tenant, 'Cliente Local');
        $this->customer($this->other, 'Cliente Externo');

        $page = $this->get($this->url())->assertOk()->assertSee('Cliente Local')->assertDontSee('Cliente Externo');
        $this->updatePage($page, ListCustomers::class, ['tableSearch' => 'Cliente'])
            ->assertOk()
            ->assertSee('Cliente Local')
            ->assertDontSee('Cliente Externo');

        $this->assertFalse(app(TenantContext::class)->has());
    }

    public function test_empty_search_results_explain_how_to_return_to_the_list(): void
    {
        $this->signIn(Role::Manager);
        $page = $this->get('/painel/'.$this->tenant->slug.'/clientes')->assertOk()
            ->assertDontSee('Ajuste a busca ou remova os filtros');

        $this->updatePage($page, ListCustomers::class, ['tableSearch' => 'Busca sem resultado'])
            ->assertOk()->assertSee('Ajuste a busca ou remova os filtros');
    }

    public function test_manager_can_create_and_edit_a_customer_but_cannot_change_ownership(): void
    {
        $this->signIn(Role::Manager);
        $page = $this->get($this->url('/criar'))->assertOk();

        $this->updatePage($page, CreateCustomer::class, [
            'data.name' => 'Ana Cliente',
            'data.phone' => '(11) 99999-0000',
            'data.email' => 'ana@example.com',
            'data.tenant_id' => $this->other->id,
        ], 'create')->assertOk()->assertJsonStructure(['components' => [['effects' => ['redirect']]]]);

        $customer = app(TenantContext::class)->run($this->tenant, fn () => Customer::query()->sole());
        $page = $this->get($this->url('/'.$customer->id.'/editar'))->assertOk()->assertSee('Ana Cliente');

        $this->updatePage($page, EditCustomer::class, [
            'data.name' => 'Ana Atualizada',
            'data.is_active' => false,
            'data.tenant_id' => $this->other->id,
        ], 'save')->assertOk();

        $this->assertDatabaseHas('customers', [
            'id' => $customer->id,
            'tenant_id' => $this->tenant->id,
            'name' => 'Ana Atualizada',
            'phone' => '(11) 99999-0000',
            'email' => 'ana@example.com',
            'is_active' => false,
        ]);
    }

    public function test_whatsapp_consent_is_recorded_and_revoked_when_the_number_changes(): void
    {
        $this->signIn(Role::Manager);
        $page = $this->get($this->url('/criar'))->assertOk()->assertSee('Cliente autorizou contato pelo WhatsApp');

        $this->updatePage($page, CreateCustomer::class, [
            'data.name' => 'Cliente WhatsApp',
            'data.phone' => '99999-0000',
            'data.whatsapp_consent' => true,
        ], 'create')->assertOk();
        $this->assertDatabaseEmpty('customers');
        $this->updatePage($page, CreateCustomer::class, [
            'data.name' => 'Cliente WhatsApp',
            'data.phone' => '(11) 99999-0000',
            'data.whatsapp_consent' => true,
        ], 'create')->assertOk();

        $customer = app(TenantContext::class)->run($this->tenant, fn () => Customer::query()->sole());
        $this->assertNotNull($customer->whatsapp_consented_at);
        $page = $this->get($this->url('/'.$customer->id.'/editar'))->assertOk();
        $this->updatePage($page, EditCustomer::class, [
            'data.phone' => '(11) 98888-0000',
            'data.whatsapp_consent' => true,
        ], 'save')->assertOk();
        $this->assertDatabaseHas('customers', [
            'id' => $customer->id,
            'phone' => '(11) 98888-0000',
            'whatsapp_consented_at' => null,
        ]);
    }

    public function test_reminder_consent_is_bound_to_the_email_address(): void
    {
        $this->signIn(Role::Manager);
        $page = $this->get($this->url('/criar'))->assertOk()->assertSee('Cliente autorizou lembretes por e-mail');
        $this->updatePage($page, CreateCustomer::class, [
            'data.name' => 'Cliente de lembretes',
            'data.email' => 'cliente@example.test',
            'data.reminder_email_consent' => true,
        ], 'create')->assertOk();

        $customer = app(TenantContext::class)->run($this->tenant, fn () => Customer::query()->sole());
        $this->assertNotNull($customer->reminder_email_consented_at);
        $page = $this->get($this->url('/'.$customer->id.'/editar'))->assertOk();
        $this->updatePage($page, EditCustomer::class, [
            'data.email' => 'outro@example.test',
            'data.reminder_email_consent' => true,
        ], 'save')->assertOk();
        $this->assertDatabaseHas('customers', [
            'id' => $customer->id,
            'email' => 'outro@example.test',
            'reminder_email_consented_at' => null,
        ]);
    }

    public function test_access_requires_permissions_and_records_from_the_current_company(): void
    {
        $local = $this->customer($this->tenant, 'Local');
        $foreign = $this->customer($this->other, 'Externo');
        $this->signIn(Role::Barber);

        $this->get($this->url('/criar'))->assertForbidden();
        $this->get($this->url('/'.$local->id.'/editar'))->assertForbidden();

        $manager = $this->signIn(Role::Manager);
        $this->get($this->url('/'.$foreign->id.'/editar'))->assertNotFound();
        $this->get('/painel/'.$this->other->slug.'/clientes')->assertNotFound();

        $page = $this->get($this->url())->assertOk();
        $manager->syncRoles([]);
        $this->updatePage($page, ListCustomers::class, ['tableSearch' => 'Local'])->assertForbidden();
        $this->get($this->url())->assertForbidden();
    }

    public function test_invalid_contact_data_and_missing_context_prevent_writes(): void
    {
        $this->signIn(Role::Manager);
        $page = $this->get($this->url('/criar'))->assertOk();

        $response = $this->updatePage($page, CreateCustomer::class, [
            'data.name' => '',
            'data.email' => 'inválido',
            'data.phone' => 'abc',
        ], 'create')->assertOk();

        $errors = json_decode($response->json('components.0.snapshot'), true, flags: JSON_THROW_ON_ERROR)['memo']['errors'];
        $this->assertArrayHasKey('data.name', $errors);
        $this->assertArrayHasKey('data.email', $errors);

        $response = $this->updatePage($page, CreateCustomer::class, [
            'data.name' => 'Cliente',
            'data.phone' => 'abc',
        ], 'create')->assertOk();
        $errors = json_decode($response->json('components.0.snapshot'), true, flags: JSON_THROW_ON_ERROR)['memo']['errors'];
        $this->assertArrayHasKey('data.phone', $errors);
        $this->assertDatabaseEmpty('customers');

        $this->expectException(AuthorizationException::class);
        app(SaveCustomer::class)->handle(['name' => 'Cliente', 'is_active' => true]);
    }

    private function signIn(Role $role): User
    {
        $user = User::factory()->forTenant($this->tenant)->create();
        $user->assignRole($role->value);
        $this->actingAs($user);

        return $user;
    }

    private function customer(Tenant $tenant, string $name): Customer
    {
        return app(TenantContext::class)->run($tenant, fn () => Customer::query()->create(['name' => $name]));
    }

    private function url(string $suffix = ''): string
    {
        return '/painel/'.$this->tenant->slug.'/clientes'.$suffix;
    }
}
