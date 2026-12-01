<?php

namespace App\Policies;

use App\Enums\Permission;
use App\Enums\PlanFeature;
use App\Models\Supplier;
use App\Models\User;
use App\Services\Subscriptions\PlanAccess;
use App\Support\Tenancy\TenantContext;

class SupplierPolicy
{
    public function viewAny(User $user): bool
    {
        return $this->allows($user);
    }

    public function view(User $user, Supplier $supplier): bool
    {
        return $supplier->tenant_id === $user->tenant_id && $this->viewAny($user);
    }

    public function create(User $user): bool
    {
        return $this->allows($user);
    }

    public function update(User $user, Supplier $supplier): bool
    {
        return $supplier->tenant_id === $user->tenant_id && $this->create($user);
    }

    private function allows(User $user): bool
    {
        $tenant = app(TenantContext::class)->get();

        return $tenant !== null && $user->canAccessTenant($tenant) && app(PlanAccess::class)->allows(PlanFeature::Inventory, $tenant) && $user->can(Permission::SuppliersManage->value);
    }
}
