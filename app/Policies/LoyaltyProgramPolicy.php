<?php

namespace App\Policies;

use App\Enums\Permission;
use App\Enums\PlanFeature;
use App\Models\User;
use App\Services\Subscriptions\PlanAccess;
use App\Support\Tenancy\TenantContext;

class LoyaltyProgramPolicy
{
    public function manage(User $user): bool
    {
        $tenant = app(TenantContext::class)->get();

        return $tenant !== null && $user->canAccessTenant($tenant) && app(PlanAccess::class)->allows(PlanFeature::Loyalty, $tenant) && $user->can(Permission::LoyaltyManage->value);
    }
}
