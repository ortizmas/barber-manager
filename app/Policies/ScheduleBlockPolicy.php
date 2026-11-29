<?php

namespace App\Policies;

use App\Enums\Permission;
use App\Models\ScheduleBlock;
use App\Models\User;
use App\Support\Tenancy\TenantContext;

class ScheduleBlockPolicy
{
    public function viewAny(User $user): bool
    {
        return $this->allows($user, Permission::SchedulesView);
    }

    public function view(User $user, ScheduleBlock $block): bool
    {
        return $block->tenant_id === $user->tenant_id && $this->viewAny($user);
    }

    public function create(User $user): bool
    {
        return $this->allows($user, Permission::SchedulesManage);
    }

    public function update(User $user, ScheduleBlock $block): bool
    {
        return $block->tenant_id === $user->tenant_id && $this->create($user);
    }

    private function allows(User $user, Permission $permission): bool
    {
        $tenant = app(TenantContext::class)->get();

        return $tenant !== null && $user->canAccessTenant($tenant) && $user->can($permission->value);
    }
}
