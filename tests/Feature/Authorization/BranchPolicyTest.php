<?php

namespace Tests\Feature\Authorization;

use App\Enums\Role;
use App\Models\Branch;
use App\Models\Tenant;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class BranchPolicyTest extends TestCase
{
    use RefreshDatabase;

    private function userFor(Tenant $tenant, Role $role): User
    {
        $this->seed(RolePermissionSeeder::class);

        $user = User::factory()->forTenant($tenant)->create();
        $user->assignRole($role->value);

        return $user;
    }

    public function test_a_master_user_can_manage_any_branch(): void
    {
        $this->seed(RolePermissionSeeder::class);

        $master = User::factory()->create();
        $master->assignRole(Role::Master->value);

        $branch = Branch::factory()->forTenant(Tenant::factory()->create())->create();

        $this->assertTrue($master->can('viewAny', Branch::class));
        $this->assertTrue($master->can('view', $branch));
        $this->assertTrue($master->can('create', Branch::class));
        $this->assertTrue($master->can('update', $branch));
        $this->assertTrue($master->can('delete', $branch));
        $this->assertTrue($master->can('restore', $branch));
    }

    public function test_a_company_owner_can_manage_their_own_branches(): void
    {
        $tenant = Tenant::factory()->create();
        $owner = $this->userFor($tenant, Role::Owner);

        $branch = Branch::factory()->forTenant($tenant)->create();

        $this->assertTrue($owner->can('viewAny', Branch::class));
        $this->assertTrue($owner->can('view', $branch));
        $this->assertTrue($owner->can('create', Branch::class));
        $this->assertTrue($owner->can('update', $branch));
        $this->assertTrue($owner->can('delete', $branch));
    }

    public function test_a_company_user_cannot_touch_another_company_branch(): void
    {
        $own = Tenant::factory()->create();
        $other = Tenant::factory()->create();

        $owner = $this->userFor($own, Role::Owner);
        $foreignBranch = Branch::factory()->forTenant($other)->create(['name' => 'Unidade Externa']);

        $this->assertFalse($owner->can('view', $foreignBranch));
        $this->assertFalse($owner->can('update', $foreignBranch));
        $this->assertFalse($owner->can('delete', $foreignBranch));
    }

    public function test_a_user_without_branch_permissions_cannot_manage_branches(): void
    {
        $tenant = Tenant::factory()->create();
        $barber = $this->userFor($tenant, Role::Barber);
        $branch = Branch::factory()->forTenant($tenant)->create();

        $this->assertFalse($barber->can('viewAny', Branch::class));
        $this->assertFalse($barber->can('create', Branch::class));
        $this->assertFalse($barber->can('update', $branch));
    }
}
