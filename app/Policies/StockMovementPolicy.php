<?php

namespace App\Policies;

use App\Enums\Permission;
use App\Enums\PlanFeature;
use App\Models\StockMovement;
use App\Models\User;
use App\Services\Subscriptions\PlanAccess;
use App\Support\Tenancy\TenantContext;

class StockMovementPolicy
{
    public function viewAny(User $user): bool
    {
        return $this->allows($user, Permission::StockView);
    }

    public function view(User $user, StockMovement $movement): bool
    {
        return $movement->tenant_id === $user->tenant_id && $this->viewAny($user);
    }

    public function create(User $user): bool
    {
        return $this->allows($user, Permission::StockManage);
    }

    private function allows(User $user, Permission $permission): bool
    {
        $tenant = app(TenantContext::class)->get();

        return $tenant !== null && $user->canAccessTenant($tenant) && app(PlanAccess::class)->allows(PlanFeature::Inventory, $tenant) && $user->can($permission->value);
    }
}
