<?php

namespace App\Policies;

use App\Enums\Permission;
use App\Models\Appointment;
use App\Models\User;
use App\Support\Tenancy\TenantContext;

class AppointmentPolicy
{
    public function viewAny(User $user): bool
    {
        return $this->allows($user, Permission::AppointmentsView);
    }

    public function view(User $user, Appointment $appointment): bool
    {
        return $appointment->tenant_id === $user->tenant_id && $this->viewAny($user);
    }

    public function create(User $user): bool
    {
        return $this->allows($user, Permission::AppointmentsManage);
    }

    public function update(User $user, Appointment $appointment): bool
    {
        return $appointment->tenant_id === $user->tenant_id && $this->create($user);
    }

    public function pay(User $user, Appointment $appointment): bool
    {
        return $this->view($user, $appointment) && $user->can(Permission::CashierManage->value);
    }

    private function allows(User $user, Permission $permission): bool
    {
        $tenant = app(TenantContext::class)->get();

        return $tenant !== null && $user->canAccessTenant($tenant) && $user->can($permission->value);
    }
}
