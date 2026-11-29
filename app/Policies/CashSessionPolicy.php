<?php

namespace App\Policies;

use App\Enums\Permission;
use App\Models\CashSession;
use App\Models\User;
use App\Support\Tenancy\TenantContext;

class CashSessionPolicy
{
    public function viewAny(User $user): bool
    {
        return $this->allows($user, Permission::CashierView);
    }

    public function view(User $user, CashSession $session): bool
    {
        return $session->tenant_id === $user->tenant_id && $this->viewAny($user);
    }

    public function create(User $user): bool
    {
        return $this->allows($user, Permission::CashierManage);
    }

    public function close(User $user, CashSession $session): bool
    {
        return $session->tenant_id === $user->tenant_id && $this->create($user);
    }

    private function allows(User $user, Permission $permission): bool
    {
        $tenant = app(TenantContext::class)->get();

        return $tenant !== null && $user->canAccessTenant($tenant) && $user->can($permission->value);
    }
}
