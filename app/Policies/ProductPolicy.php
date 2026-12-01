<?php

namespace App\Policies;

use App\Enums\Permission;
use App\Enums\PlanFeature;
use App\Models\Product;
use App\Models\User;
use App\Services\Subscriptions\PlanAccess;
use App\Support\Tenancy\TenantContext;

class ProductPolicy
{
    public function viewAny(User $user): bool
    {
        return $this->allows($user, Permission::ProductsView);
    }

    public function view(User $user, Product $product): bool
    {
        return $product->tenant_id === $user->tenant_id && $this->viewAny($user);
    }

    public function create(User $user): bool
    {
        return $this->allows($user, Permission::ProductsManage);
    }

    public function update(User $user, Product $product): bool
    {
        return $product->tenant_id === $user->tenant_id && $this->create($user);
    }

    private function allows(User $user, Permission $permission): bool
    {
        $tenant = app(TenantContext::class)->get();

        return $tenant !== null && $user->canAccessTenant($tenant) && app(PlanAccess::class)->allows(PlanFeature::Inventory, $tenant) && $user->can($permission->value);
    }
}
