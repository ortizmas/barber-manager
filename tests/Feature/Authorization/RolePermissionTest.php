<?php

namespace Tests\Feature\Authorization;

use App\Enums\Permission as PermissionEnum;
use App\Enums\Role as RoleEnum;
use App\Models\Tenant;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class RolePermissionTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolePermissionSeeder::class);
    }

    public function test_all_permissions_and_roles_are_seeded(): void
    {
        $this->assertSame(count(PermissionEnum::cases()), Permission::count());
        $this->assertSame(count(RoleEnum::cases()), Role::count());
    }

    public function test_owner_has_every_tenant_permission_but_no_platform_permission(): void
    {
        $owner = Role::findByName(RoleEnum::Owner->value);

        foreach (PermissionEnum::tenant() as $permission) {
            $this->assertTrue(
                $owner->hasPermissionTo($permission->value),
                "Owner should have [{$permission->value}]",
            );
        }

        foreach (PermissionEnum::platform() as $permission) {
            $this->assertFalse(
                $owner->hasPermissionTo($permission->value),
                "Owner should not have [{$permission->value}]",
            );
        }
    }

    public function test_manager_does_not_have_settings_permission(): void
    {
        $manager = Role::findByName(RoleEnum::Manager->value);

        $this->assertFalse($manager->hasPermissionTo(PermissionEnum::SettingsManage->value));
        $this->assertTrue($manager->hasPermissionTo(PermissionEnum::CustomersManage->value));
    }

    public function test_user_can_be_assigned_a_role_and_use_its_permissions(): void
    {
        $tenant = Tenant::factory()->create();
        $user = User::factory()->forTenant($tenant)->create();

        $user->assignRole(RoleEnum::Owner->value);

        $this->assertTrue($user->hasRole(RoleEnum::Owner->value));
        $this->assertTrue($user->can(PermissionEnum::SettingsManage->value));
        $this->assertFalse($user->can(PermissionEnum::TenantsManage->value));
    }
}
