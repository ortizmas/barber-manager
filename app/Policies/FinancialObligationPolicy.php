<?php

namespace App\Policies;

use App\Enums\Permission;
use App\Models\FinancialObligation;
use App\Models\User;
use App\Support\Tenancy\TenantContext;

class FinancialObligationPolicy
{
    public function viewAny(User $user): bool
    {
        return $this->allows($user, Permission::FinancialView);
    }

    public function view(User $user, FinancialObligation $obligation): bool
    {
        return $obligation->tenant_id === $user->tenant_id && $this->viewAny($user);
    }

    public function create(User $user): bool
    {
        return $this->allows($user, Permission::FinancialManage);
    }

    public function update(User $user, FinancialObligation $obligation): bool
    {
        return $obligation->tenant_id === $user->tenant_id && $this->create($user);
    }

    private function allows(User $user, Permission $permission): bool
    {
        $tenant = app(TenantContext::class)->get();

        return $tenant !== null && $user->canAccessTenant($tenant) && $user->can($permission->value);
    }
}
