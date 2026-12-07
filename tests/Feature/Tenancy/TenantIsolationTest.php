<?php

namespace Tests\Feature\Tenancy;

use App\Enums\Role;
use App\Exceptions\TenantNotResolvedException;
use App\Models\Branch;
use App\Models\Tenant;
use App\Models\User;
use App\Support\Tenancy\TenantContext;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class TenantIsolationTest extends TestCase
{
    use RefreshDatabase;

    public function test_context_stores_and_forgets_the_current_tenant(): void
    {
        $context = app(TenantContext::class);
        $tenant = Tenant::factory()->create();

        $this->assertFalse($context->has());

        $context->set($tenant);

        $this->assertTrue($context->has());
        $this->assertSame($tenant->id, $context->id());

        $context->forget();

        $this->assertFalse($context->has());
        $this->assertNull($context->id());
    }

    public function test_context_run_restores_the_previous_tenant(): void
    {
        $context = app(TenantContext::class);
        $first = Tenant::factory()->create();
        $second = Tenant::factory()->create();

        $context->set($first);

        $result = $context->run($second, fn (): ?int => $context->id());

        $this->assertSame($second->id, $result);
        $this->assertSame($first->id, $context->id());
    }

    public function test_queries_only_return_the_current_tenant_rows(): void
    {
        $first = Tenant::factory()->create();
        $second = Tenant::factory()->create();

        Branch::factory()->forTenant($first)->create(['name' => 'A']);

        app(TenantContext::class)->run($first, function (): void {
            $this->assertSame(1, Branch::query()->count());
        });

        app(TenantContext::class)->run($second, function (): void {
            $this->assertSame(0, Branch::query()->count());
        });
    }

    public function test_queries_return_nothing_without_tenant_context(): void
    {
        $tenant = Tenant::factory()->create();
        Branch::factory()->forTenant($tenant)->create();

        app(TenantContext::class)->forget();

        $this->assertSame(0, Branch::query()->count());
        $this->assertNull(Branch::query()->first());
    }

    public function test_creating_a_tenant_model_without_context_fails_safely(): void
    {
        $this->expectException(TenantNotResolvedException::class);

        Branch::create(['name' => 'Sem contexto']);
    }

    public function test_creating_a_tenant_model_with_context_fills_tenant_id(): void
    {
        $tenant = Tenant::factory()->create();

        $branch = app(TenantContext::class)->run(
            $tenant,
            fn (): Branch => Branch::create(['name' => 'Com contexto'])
        );

        $this->assertSame($tenant->id, $branch->tenant_id);
    }

    public function test_route_parameter_activates_the_tenant_context(): void
    {
        $tenant = Tenant::factory()->create(['slug' => 'unidade-teste']);

        Route::middleware('tenant')
            ->get('/_test/tenant/{tenant}', fn (): string => (string) app(TenantContext::class)->id());

        $this->get('/_test/tenant/unidade-teste')
            ->assertOk()
            ->assertSee((string) $tenant->id);
    }

    public function test_inactive_tenant_is_blocked_by_the_middleware(): void
    {
        Tenant::factory()->inactive()->create(['slug' => 'empresa-inativa']);

        Route::middleware('tenant')->get('/_test/inactive/{tenant}', fn (): string => 'ok');

        $this->get('/_test/inactive/empresa-inativa')->assertForbidden();
    }

    public function test_middleware_blocks_a_user_from_acting_on_another_tenant(): void
    {
        $own = Tenant::factory()->create(['slug' => 'minha-empresa']);
        Tenant::factory()->create(['slug' => 'outra-empresa']);
        $user = User::factory()->forTenant($own)->create();

        Route::middleware('tenant')->get('/_test/idor/{tenant}', fn (): string => 'ok');

        $this->actingAs($user)->get('/_test/idor/outra-empresa')->assertForbidden();
    }

    public function test_middleware_allows_a_master_user_to_act_on_any_tenant(): void
    {
        $this->seed(RolePermissionSeeder::class);
        $tenant = Tenant::factory()->create(['slug' => 'empresa-master']);
        $master = User::factory()->create()->assignRole(Role::Master->value);

        Route::middleware('tenant')
            ->get('/_test/master/{tenant}', fn (): string => (string) app(TenantContext::class)->id());

        $this->actingAs($master)
            ->get('/_test/master/empresa-master')
            ->assertOk()
            ->assertSee((string) $tenant->id);
    }

    public function test_middleware_blocks_an_inactive_user(): void
    {
        $tenant = Tenant::factory()->create(['slug' => 'empresa-ativa']);
        $user = User::factory()->forTenant($tenant)->inactive()->create();

        Route::middleware('tenant')->get('/_test/inativo/{tenant}', fn (): string => 'ok');

        $this->actingAs($user)->get('/_test/inativo/empresa-ativa')->assertForbidden();
    }

    public function test_middleware_resolves_the_tenant_from_the_authenticated_user(): void
    {
        $tenant = Tenant::factory()->create();
        $user = User::factory()->forTenant($tenant)->create();

        Route::middleware('tenant')
            ->get('/_test/contexto', fn (): string => (string) app(TenantContext::class)->id());

        $this->actingAs($user)
            ->get('/_test/contexto')
            ->assertOk()
            ->assertSee((string) $tenant->id);
    }
}
