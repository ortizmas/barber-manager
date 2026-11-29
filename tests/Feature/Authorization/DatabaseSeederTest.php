<?php

namespace Tests\Feature\Authorization;

use App\Enums\Permission as PermissionEnum;
use App\Enums\Role as RoleEnum;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * Guards against a regression where the top-level DatabaseSeeder (which wraps
 * seeding in WithoutModelEvents) fails to resolve permissions because Spatie's
 * permission cache was not refreshed.
 */
class DatabaseSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_seeds_roles_and_permissions_on_an_empty_database(): void
    {
        $this->seed(DatabaseSeeder::class);

        $this->assertSame(count(PermissionEnum::cases()), Permission::count());
        $this->assertSame(count(RoleEnum::cases()), Role::count());

        $master = Role::findByName(RoleEnum::Master->value);

        $this->assertSame(count(PermissionEnum::platform()), $master->permissions()->count());
    }
}
