<?php

namespace Tests\Feature\Filament;

use App\Enums\Role;
use App\Filament\Resources\TenantUsers\UserResource as TenantUsersResource;
use App\Models\Branch;
use App\Models\Tenant;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MasterPanelSmokeTest extends TestCase
{
    use RefreshDatabase;

    private function master(): User
    {
        $this->seed(RolePermissionSeeder::class);

        $user = User::factory()->create();
        $user->assignRole(Role::Master->value);

        return $user;
    }

    public function test_master_panel_pages_render(): void
    {
        $master = $this->master();

        $tenant = Tenant::factory()->create();
        $branch = Branch::factory()->forTenant($tenant)->create();
        $tenantUser = User::factory()->forTenant($tenant)->create();
        $tenantUser->branches()->attach($branch);

        $this->actingAs($master)->get('/admin')->assertOk();
        $this->actingAs($master)->get('/admin/tenants')->assertOk();
        $this->actingAs($master)->get('/admin/platform-users')->assertOk();
        $this->actingAs($master)->get('/admin/tenant-users')->assertOk();
        $this->actingAs($master)->get('/admin/tenant-users/create')->assertOk();
        $this->actingAs($master)->get('/admin/tenant-users/'.$tenantUser->id.'/edit')->assertOk();
    }

    public function test_tenant_users_resource_is_scoped_and_counts_branches(): void
    {
        $master = $this->master();

        $tenant = Tenant::factory()->create();
        $branch = Branch::factory()->forTenant($tenant)->create();
        $tenantUser = User::factory()->forTenant($tenant)->create();
        $tenantUser->branches()->attach($branch);

        // Platform users are never shown by the tenant users resource.
        $this->assertNull(
            TenantUsersResource::getEloquentQuery()->whereKey($master->id)->first(),
        );

        // Branch counters must not be collapsed by the tenant global scope,
        // even though the master panel runs without a tenant context.
        $record = TenantUsersResource::getEloquentQuery()->whereKey($tenantUser->id)->first();

        $this->assertNotNull($record);
        $this->assertSame(1, $record->branches_count);
    }
}
