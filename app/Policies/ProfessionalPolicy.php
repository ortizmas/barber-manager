<?php

namespace App\Policies;

use App\Enums\Permission;
use App\Models\Professional;
use App\Models\User;
use App\Support\Tenancy\TenantContext;

class ProfessionalPolicy
{
    public function viewAny(User $user): bool
    {
        return $this->allows($user, Permission::ProfessionalsView);
    }

    public function view(User $user, Professional $professional): bool
    {
        return $professional->tenant_id === $user->tenant_id && $this->viewAny($user);
    }

    public function create(User $user): bool
    {
        return $this->allows($user, Permission::ProfessionalsManage);
    }

    public function update(User $user, Professional $professional): bool
    {
        return $professional->tenant_id === $user->tenant_id && $this->create($user);
    }

    private function allows(User $user, Permission $permission): bool
    {
        $tenant = app(TenantContext::class)->get();

        return $tenant !== null && $user->canAccessTenant($tenant) && $user->can($permission->value);
    }
}
