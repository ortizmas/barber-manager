<?php

namespace Tests\Feature\Filament;

use App\Actions\Branches\CreateBranch;
use App\Actions\Plans\SavePlan;
use App\Actions\Professionals\SaveProfessional;
use App\Actions\Subscriptions\CancelSubscription;
use App\Actions\Subscriptions\CreateSubscription;
use App\Enums\PlanFeature;
use App\Enums\Role;
use App\Filament\Company\Pages\LoyaltySettings;
use App\Filament\Company\Resources\Professionals\Pages\CreateProfessional;
use App\Filament\Resources\Plans\Pages\EditPlan;
use App\Filament\Resources\TenantUsers\Pages\CreateUser;
use App\Filament\Resources\TenantUsers\Pages\EditUser;
use App\Models\Plan;
use App\Models\Tenant;
use App\Models\User;
use App\Services\Subscriptions\PlanAccess;
use App\Support\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Spatie\Permission\Models\Role as PermissionRole;
use Tests\TestCase;

class PlanAccessTest extends TestCase
{
    use RefreshDatabase;
    use UpdatesLivewirePage;

    private Tenant $tenant;

    private User $master;

    private Plan $plan;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolePermissionSeeder::class);
        $this->travelTo(CarbonImmutable::parse('2026-12-07 14:00:00 UTC'));
        $this->tenant = Tenant::factory()->create(['public_booking_enabled' => true]);
        $this->master = User::factory()->create(['tenant_id' => null])->assignRole(Role::Master->value);
        $this->actingAs($this->master);
        $this->plan = Plan::query()->create([
            'name' => 'Plano base', 'code' => 'controle', 'billing_interval' => 'monthly', 'price' => '50.00',
        ]);
    }

    public function test_master_configures_rules_and_backend_blocks_the_modules_for_the_correct_tenant(): void
    {
        $this->subscribe($this->tenant);
        $neighbor = Tenant::factory()->create(['public_booking_enabled' => true]);
        $page = $this->get('/admin/planos/'.$this->plan->id.'/edit')->assertOk()
            ->assertSee('Acesso aos módulos')->assertSee('Limites de cadastro');
        $result = $this->updatePage($page, EditPlan::class, [
            'data.disabled_features' => array_column(PlanFeature::cases(), 'value'),
            'data.max_branches' => 2, 'data.max_professionals' => 1, 'data.max_users' => 3,
        ], 'save')->assertOk();
        $errors = json_decode($result->json('components.0.snapshot'), true, flags: JSON_THROW_ON_ERROR)['memo']['errors'];
        $this->assertEmpty($errors, json_encode($errors));
        $this->assertSame(1, $this->plan->refresh()->max_professionals);
        $this->assertCount(4, $this->plan->disabled_features);

        $this->signInTenant($this->tenant);
        foreach (['produtos', 'fornecedores', 'movimentacoes-de-estoque', 'saldo-de-estoque', 'compras-e-vendas',
            'programa-de-fidelidade', 'cupons', 'assinantes-do-clube', 'relatorios-financeiros'] as $path) {
            $this->get('/painel/'.$this->tenant->slug.'/'.$path)->assertForbidden()
                ->assertSee('Módulo não incluído no plano')
                ->assertSee('Voltar à visão geral');
        }
        $this->get('/agendar/'.$this->tenant->slug)->assertNotFound()
            ->assertSee('Agendamento online indisponível')->assertDontSee($this->tenant->name);
        $this->get('/agendar/empresa-inexistente')->assertNotFound()
            ->assertSee('Agendamento online indisponível');
        $this->get('/painel/'.$neighbor->slug.'/produtos')->assertNotFound()
            ->assertDontSee('Módulo não incluído no plano');
        $this->getJson('/painel/'.$this->tenant->slug.'/produtos')->assertForbidden();
        $this->postJson(route('company.reports.export', ['tenant' => $this->tenant, 'report' => 'financeiro']), [
            'from' => '2026-12-01', 'until' => '2026-12-31',
        ])->assertForbidden();

        $this->signInTenant($neighbor);
        $this->get('/painel/'.$neighbor->slug.'/produtos')->assertOk();
        $this->get('/painel/'.$neighbor->slug.'/relatorios-financeiros')->assertOk();
        $this->get('/agendar/'.$neighbor->slug)->assertOk();
    }

    public function test_rechecks_livewire_access_and_retains_started_rules_after_expiration(): void
    {
        $this->subscribe($this->tenant);
        $this->signInTenant($this->tenant);
        $page = $this->get('/painel/'.$this->tenant->slug.'/programa-de-fidelidade')->assertOk();
        $this->plan->update(['disabled_features' => [PlanFeature::Loyalty->value]]);
        $this->updatePage($page, LoyaltySettings::class, ['data.is_enabled' => true], 'save')->assertForbidden();

        $this->travelTo(CarbonImmutable::parse('2027-01-08 14:00:00 UTC'));
        $this->assertFalse(app(PlanAccess::class)->allows(PlanFeature::Loyalty, $this->tenant));

        $other = Tenant::factory()->create();
        $this->actingAs($this->master);
        $this->subscribe($other, '2027-01-09');
        $this->assertTrue(app(PlanAccess::class)->allows(PlanFeature::Loyalty, $other));
    }

    public function test_enforces_creation_limits_without_blocking_edits_or_other_companies(): void
    {
        $this->plan->update(['max_branches' => 1, 'max_professionals' => 1, 'max_users' => 1]);
        $this->subscribe($this->tenant);
        $other = Tenant::factory()->create();
        $branches = app(CreateBranch::class);
        $branch = $branches->handle($this->tenant, ['name' => 'Central']);
        $branch->delete();
        $this->assertInvalid(fn () => $branches->handle($this->tenant, ['name' => 'Filial']), 'data.name');
        $branches->handle($other, ['name' => 'Outra empresa']);

        $this->signInTenant($this->tenant);
        app(TenantContext::class)->run($this->tenant, function (): void {
            $action = app(SaveProfessional::class);
            $first = $action->handle(['name' => 'Primeiro', 'is_active' => false, 'service_ids' => []]);
            $this->assertInvalid(fn () => $action->handle(['name' => 'Segundo', 'is_active' => true]), 'data.name');
            $this->assertSame('Editado', $action->handle(['name' => 'Editado', 'is_active' => true], $first)->name);
        });

        $this->actingAs($this->master);
        $create = $this->get('/admin/tenant-users/create')->assertOk();
        $result = $this->updatePage($create, CreateUser::class, [
            'data.tenant_id' => $this->tenant->id, 'data.name' => 'Segundo usuário',
            'data.email' => 'segundo@example.test', 'data.password' => 'test-password',
            'data.roles' => [PermissionRole::findByName(Role::Barber->value)->id],
        ], 'create')->assertOk();
        $errors = json_decode($result->json('components.0.snapshot'), true, flags: JSON_THROW_ON_ERROR)['memo']['errors'];
        $this->assertArrayHasKey('data.tenant_id', $errors);
        $this->assertDatabaseMissing('users', ['email' => 'segundo@example.test']);

        $external = User::factory()->forTenant($other)->create()->assignRole(Role::Barber->value);
        $edit = $this->get('/admin/tenant-users/'.$external->id.'/edit')->assertOk();
        $result = $this->updatePage($edit, EditUser::class, ['data.tenant_id' => $this->tenant->id], 'save')->assertOk();
        $errors = json_decode($result->json('components.0.snapshot'), true, flags: JSON_THROW_ON_ERROR)['memo']['errors'];
        $this->assertArrayHasKey('data.tenant_id', $errors);
        $this->assertSame($other->id, $external->refresh()->tenant_id);
    }

    public function test_rejects_unknown_features_and_invalid_limits(): void
    {
        $action = app(SavePlan::class);
        $details = ['name' => 'Base', 'price' => '0', 'billing_interval' => 'annual', 'is_active' => true];
        $this->assertInvalid(fn () => $action->handle(['disabled_features' => ['unknown']] + $details, $this->plan), 'data.disabled_features.0');
        $this->assertInvalid(fn () => $action->handle(['max_users' => -1] + $details, $this->plan), 'data.max_users');
    }

    public function test_trial_professional_quota_uses_the_linked_plan_after_canceling_before_start(): void
    {
        $this->tenant->update(['trial_ends_at' => now()->addDays(3)]);
        $this->plan->update(['max_professionals' => 2]);
        $subscription = app(CreateSubscription::class)->handle([
            'tenant_id' => $this->tenant->id, 'plan_id' => $this->plan->id, 'starts_on' => '2027-01-09',
        ], Str::uuid()->toString());
        app(CancelSubscription::class)->handle($subscription, 'Cancelada antes de iniciar');

        $this->signInTenant($this->tenant);
        app(TenantContext::class)->run($this->tenant, function (): void {
            foreach (['Primeiro', 'Segundo'] as $name) {
                app(SaveProfessional::class)->handle(['name' => $name, 'is_active' => true]);
            }
        });

        $page = $this->get('/painel/'.$this->tenant->slug.'/profissionais/criar')->assertOk();
        $result = $this->updatePage($page, CreateProfessional::class, ['data.name' => 'Terceiro'], 'create')->assertOk();
        $errors = json_decode($result->json('components.0.snapshot'), true, flags: JSON_THROW_ON_ERROR)['memo']['errors'];
        $this->assertArrayHasKey('data.name', $errors);
        $this->assertDatabaseCount('professionals', 2);

        $other = Tenant::factory()->create(['trial_ends_at' => now()->addDays(3)]);
        $this->signInTenant($other);
        app(TenantContext::class)->run($other, fn () => app(SaveProfessional::class)->handle(['name' => 'Outra empresa', 'is_active' => true]));
        $this->assertDatabaseHas('professionals', ['tenant_id' => $other->id, 'name' => 'Outra empresa']);
    }

    public function test_trial_enforces_blocked_modules_after_the_linked_subscription_is_canceled_before_start(): void
    {
        $this->tenant->update(['trial_ends_at' => now()->addDays(3)]);
        $this->plan->update(['disabled_features' => array_column(PlanFeature::cases(), 'value')]);
        $subscription = app(CreateSubscription::class)->handle([
            'tenant_id' => $this->tenant->id, 'plan_id' => $this->plan->id, 'starts_on' => '2027-01-09',
        ], Str::uuid()->toString());
        app(CancelSubscription::class)->handle($subscription, 'Cancelada antes de iniciar');

        $this->signInTenant($this->tenant);
        $base = '/painel/'.$this->tenant->slug;
        $this->get($base)->assertOk();
        foreach (['produtos', 'relatorios-financeiros', 'cupons'] as $path) {
            $this->get($base.'/'.$path)->assertForbidden();
        }
        $this->get('/agendar/'.$this->tenant->slug)->assertNotFound();

        $other = Tenant::factory()->create(['trial_ends_at' => now()->addDays(3), 'public_booking_enabled' => true]);
        $this->signInTenant($other);
        $this->get('/painel/'.$other->slug.'/produtos')->assertOk();
        $this->get('/agendar/'.$other->slug)->assertOk();
    }

    private function subscribe(Tenant $tenant, ?string $start = null): void
    {
        app(CreateSubscription::class)->handle([
            'tenant_id' => $tenant->id, 'plan_id' => $this->plan->id, 'starts_on' => $start,
        ], (string) Str::uuid());
    }

    private function signInTenant(Tenant $tenant): void
    {
        $this->actingAs(User::factory()->forTenant($tenant)->create()->assignRole(Role::Owner->value));
    }

    private function assertInvalid(\Closure $call, string $field): void
    {
        try {
            $call();
            self::fail('A operação deveria ser rejeitada.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey($field, $exception->errors());
        }
    }
}
