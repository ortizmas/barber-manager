<?php

namespace App\Policies;

use App\Enums\Permission;
use App\Models\User;
use App\Support\Tenancy\TenantContext;

class LoyaltyProgramPolicy
{
    public function manage(User $user): bool
    {
        $tenant = app(TenantContext::class)->get();

        return $tenant !== null && $user->canAccessTenant($tenant) && $user->can(Permission::LoyaltyManage->value);
    }
}
