<?php

namespace Database\Seeders;

use App\Enums\Permission as PermissionEnum;
use App\Enums\Role as RoleEnum;
use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

class RolePermissionSeeder extends Seeder
{
    /**
     * Seed the roles and their permissions.
     */
    public function run(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        foreach (PermissionEnum::cases() as $permission) {
            Permission::findOrCreate($permission->value);
        }

        // Refresh the registrar cache before resolving role permissions. Model
        // events that would normally invalidate it may be suppressed when this
        // seeder runs through DatabaseSeeder (WithoutModelEvents), so we clear
        // it explicitly to resolve names against the freshly created records.
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        foreach (RoleEnum::cases() as $role) {
            $roleModel = Role::findOrCreate($role->value);

            $roleModel->syncPermissions(
                array_map(
                    fn (PermissionEnum $permission): string => $permission->value,
                    $role->permissions(),
                ),
            );
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
}
