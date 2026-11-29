<?php

namespace App\Policies;

use App\Enums\Permission;
use App\Models\Service;
use App\Models\User;
use App\Support\Tenancy\TenantContext;

class ServicePolicy
{
    public function viewAny(User $user): bool
    {
        return $this->allows($user, Permission::ServicesView);
    }

    public function view(User $user, Service $service): bool
    {
        return $service->tenant_id === $user->tenant_id && $this->viewAny($user);
    }

    public function create(User $user): bool
    {
        return $this->allows($user, Permission::ServicesManage);
    }

    public function update(User $user, Service $service): bool
    {
        return $service->tenant_id === $user->tenant_id && $this->create($user);
    }

    private function allows(User $user, Permission $permission): bool
    {
        $tenant = app(TenantContext::class)->get();

        return $tenant !== null && $user->canAccessTenant($tenant) && $user->can($permission->value);
    }
}
