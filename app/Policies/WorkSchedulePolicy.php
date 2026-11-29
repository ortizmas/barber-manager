<?php

namespace App\Policies;

use App\Enums\Permission;
use App\Models\User;
use App\Models\WorkSchedule;
use App\Support\Tenancy\TenantContext;

class WorkSchedulePolicy
{
    public function viewAny(User $user): bool
    {
        return $this->allows($user, Permission::SchedulesView);
    }

    public function view(User $user, WorkSchedule $schedule): bool
    {
        return $schedule->tenant_id === $user->tenant_id && $this->viewAny($user);
    }

    public function create(User $user): bool
    {
        return $this->allows($user, Permission::SchedulesManage);
    }

    public function update(User $user, WorkSchedule $schedule): bool
    {
        return $schedule->tenant_id === $user->tenant_id && $this->create($user);
    }

    private function allows(User $user, Permission $permission): bool
    {
        $tenant = app(TenantContext::class)->get();

        return $tenant !== null && $user->canAccessTenant($tenant) && $user->can($permission->value);
    }
}
