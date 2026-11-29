<?php

namespace App\Policies;

use App\Enums\Permission;
use App\Models\Commission;
use App\Models\User;
use App\Support\Tenancy\TenantContext;

class CommissionPolicy
{
    public function viewAny(User $user): bool
    {
        $tenant = app(TenantContext::class)->get();

        return $tenant !== null && $user->canAccessTenant($tenant)
            && $user->can(Permission::CommissionsView->value)
            && ($user->can(Permission::CommissionsManage->value) || $user->can(Permission::FinancialView->value));
    }

    public function view(User $user, Commission $commission): bool
    {
        return $commission->tenant_id === $user->tenant_id && $this->viewAny($user);
    }

    public function pay(User $user, Commission $commission): bool
    {
        return $this->view($user, $commission)
            && $user->can(Permission::CommissionsManage->value)
            && $user->can(Permission::FinancialManage->value);
    }

    public function configure(User $user): bool
    {
        return $this->viewAny($user) && $user->can(Permission::CommissionsManage->value);
    }
}
