<?php

namespace Tests\Feature\Filament;

use App\Actions\PaymentMethods\SavePaymentMethod;
use App\Enums\PaymentMethodType;
use App\Enums\Permission;
use App\Enums\Role;
use App\Filament\Company\Resources\PaymentMethods\Pages\CreatePaymentMethod;
use App\Filament\Company\Resources\PaymentMethods\Pages\EditPaymentMethod;
use App\Filament\Company\Resources\PaymentMethods\Pages\ListPaymentMethods;
use App\Models\PaymentMethod;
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

class PaymentMethodPanelTest extends TestCase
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
        $this->method($this->tenant, 'Pix Local', PaymentMethodType::Pix);
        $this->method($this->tenant, 'Dinheiro Local', PaymentMethodType::Cash);
        $this->method($this->other, 'Pix Externo', PaymentMethodType::Pix);

        $page = $this->get($this->url())->assertOk()
            ->assertSee('Pix Local')->assertSee('Dinheiro Local')->assertDontSee('Pix Externo');

        $response = $this->updatePage($page, ListPaymentMethods::class, [
            'tableSearch' => 'Local',
            'tableFilters.type.value' => PaymentMethodType::Pix->value,
        ])->assertOk();

        $response->assertSee('Pix Local')->assertDontSee('Dinheiro Local')->assertDontSee('Pix Externo');
        $this->assertFalse(app(TenantContext::class)->has());
    }

    public function test_manager_can_create_edit_disable_and_reactivate_a_payment_method(): void
    {
        $this->signIn();
        $page = $this->get($this->url('/criar'))->assertOk();

        $this->updatePage($page, CreatePaymentMethod::class, [
            'data.name' => '  Dinheiro balcão  ',
            'data.type' => PaymentMethodType::Cash->value,
            'data.description' => 'Pagamentos presenciais.',
            'data.tenant_id' => $this->other->id,
        ], 'create')->assertOk()->assertJsonStructure(['components' => [['effects' => ['redirect']]]]);

        $method = app(TenantContext::class)->run($this->tenant, fn () => PaymentMethod::query()->sole());
        $this->assertTrue($method->is_active);
        $this->assertSame('Dinheiro balcão', $method->name);
        $this->assertSame(PaymentMethodType::Cash, $method->type);

        $edit = $this->url('/'.$method->id.'/editar');
        $page = $this->get($edit)->assertOk();
        $this->updatePage($page, EditPaymentMethod::class, [
            'data.name' => 'Dinheiro unidade',
            'data.is_active' => false,
            'data.tenant_id' => $this->other->id,
        ], 'save')->assertOk();

        $this->assertDatabaseHas('payment_methods', [
            'id' => $method->id,
            'tenant_id' => $this->tenant->id,
            'name' => 'Dinheiro unidade',
            'type' => PaymentMethodType::Cash->value,
            'description' => 'Pagamentos presenciais.',
            'is_active' => false,
        ]);

        $page = $this->get($this->url())->assertOk();
        $this->updatePage($page, ListPaymentMethods::class, [
            'tableFilters.is_active.value' => '1',
        ])->assertOk()->assertDontSee('Dinheiro unidade');

        $page = $this->get($edit)->assertOk();
        $this->updatePage($page, EditPaymentMethod::class, [
            'data.is_active' => true,
            'data.type' => PaymentMethodType::Pix->value,
        ], 'save')->assertOk();
        $this->assertDatabaseHas('payment_methods', [
            'id' => $method->id,
            'is_active' => true,
            'type' => PaymentMethodType::Pix->value,
        ]);
    }

    public function test_names_are_unique_per_company_across_types_even_when_inactive(): void
    {
        $this->signIn();
        $this->method($this->other, 'Balcão', PaymentMethodType::Pix);

        $page = $this->get($this->url('/criar'))->assertOk();
        $this->updatePage($page, CreatePaymentMethod::class, [
            'data.name' => 'Balcão',
            'data.type' => PaymentMethodType::Cash->value,
            'data.is_active' => false,
        ], 'create')->assertOk()->assertJsonStructure(['components' => [['effects' => ['redirect']]]]);

        $page = $this->get($this->url('/criar'))->assertOk();
        $response = $this->updatePage($page, CreatePaymentMethod::class, [
            'data.name' => 'Balcão',
            'data.type' => PaymentMethodType::Pix->value,
        ], 'create')->assertOk();
        $this->assertArrayHasKey('data.name', $this->errors($response));

        $method = $this->method($this->tenant, 'Maquininha', PaymentMethodType::CreditCard);
        $page = $this->get($this->url('/'.$method->id.'/editar'))->assertOk();
        $response = $this->updatePage($page, EditPaymentMethod::class, ['data.name' => 'Balcão'], 'save')->assertOk();
        $this->assertArrayHasKey('data.name', $this->errors($response));
        $this->assertDatabaseHas('payment_methods', ['id' => $method->id, 'name' => 'Maquininha']);
        $this->assertDatabaseCount('payment_methods', 3);
    }

    public function test_permissions_are_enforced_on_initial_and_livewire_requests(): void
    {
        $local = $this->method($this->tenant, 'Local', PaymentMethodType::Cash);
        $foreign = $this->method($this->other, 'Externo', PaymentMethodType::Cash);
        $this->signIn(Role::Receptionist);
        $this->get($this->url())->assertForbidden();

        $viewer = $this->signIn(null);
        $viewer->givePermissionTo(Permission::FinancialView->value);

        $this->get($this->url())->assertOk();
        $this->get($this->url('/criar'))->assertForbidden();
        $this->get($this->url('/'.$local->id.'/editar'))->assertForbidden();

        $manager = $this->signIn();
        $this->get($this->url('/'.$foreign->id.'/editar'))->assertNotFound();
        $this->get('/painel/'.$this->other->slug.'/metodos-de-pagamento')->assertNotFound();

        $page = $this->get($this->url('/'.$local->id.'/editar'))->assertOk();
        $manager->syncRoles([]);
        $this->updatePage($page, EditPaymentMethod::class, ['data.name' => 'Alterado'], 'save')->assertForbidden();
        $this->get($this->url())->assertForbidden();
        $this->assertDatabaseHas('payment_methods', ['id' => $local->id, 'name' => 'Local']);
    }

    public function test_backend_rejects_invalid_type_and_missing_tenant_context(): void
    {
        $this->signIn();
        $data = ['name' => 'Inválida', 'type' => 'transfer', 'is_active' => true];

        app(TenantContext::class)->run($this->tenant, function () use ($data): void {
            try {
                app(SavePaymentMethod::class)->handle($data);
                self::fail('O backend aceitou um método de pagamento com tipo inválido.');
            } catch (ValidationException $exception) {
                $this->assertArrayHasKey('data.type', $exception->errors());
            }
        });

        $this->assertDatabaseEmpty('payment_methods');
        $this->expectException(AuthorizationException::class);
        app(SavePaymentMethod::class)->handle($data);
    }

    public function test_database_enforces_category_types(): void
    {
        try {
            DB::transaction(fn () => DB::table('payment_methods')->insert([
                'tenant_id' => $this->tenant->id,
                'name' => 'Inválida',
                'type' => 'voucher_unknown',
            ]));
            self::fail('O PostgreSQL aceitou um método de pagamento com tipo inválido.');
        } catch (QueryException $exception) {
            $this->assertSame('23514', $exception->getCode());
        }

        $this->assertDatabaseEmpty('payment_methods');
    }

    public function test_every_payment_method_type_can_be_persisted(): void
    {
        $context = app(TenantContext::class);

        foreach (PaymentMethodType::cases() as $type) {
            $method = $this->method($this->tenant, $type->getLabel(), $type);

            $this->assertSame($type, $context->run($this->tenant, fn () => $method->fresh()->type));
        }
    }

    private function errors(TestResponse $response): array
    {
        return json_decode($response->json('components.0.snapshot'), true, flags: JSON_THROW_ON_ERROR)['memo']['errors'];
    }

    private function method(Tenant $tenant, string $name, PaymentMethodType $type): PaymentMethod
    {
        return app(TenantContext::class)->run($tenant, fn () => PaymentMethod::query()->create([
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
        return '/painel/'.$this->tenant->slug.'/metodos-de-pagamento'.$suffix;
    }
}
