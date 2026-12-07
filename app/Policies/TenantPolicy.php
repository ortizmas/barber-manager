<?php

namespace App\Policies;

use App\Enums\Permission;
use App\Enums\PlanFeature;
use App\Models\SupportSession;
use App\Models\Tenant;
use App\Models\User;
use App\Services\Subscriptions\PlanAccess;
use App\Services\Subscriptions\SubscriptionBilling;
use App\Services\Subscriptions\TenantTrial;

/**
 * Authorization for platform-level management of tenants (companies).
 *
 * Only platform administrators (master users, bound to no tenant) hold the
 * `tenants.manage` permission, so these abilities effectively gate the master
 * panel. Authorization always runs in the backend — hiding navigation items is
 * not access control.
 */
class TenantPolicy
{
    public function bookPublicly(?User $user, Tenant $tenant): bool
    {
        return ! $tenant->trashed() && $tenant->isActive() && $tenant->public_booking_enabled
            && app(TenantTrial::class)->allowsAccess($tenant)
            && app(SubscriptionBilling::class)->allowsAccess($tenant)
            && app(PlanAccess::class)->allows(PlanFeature::PublicBooking, $tenant);
    }

    public function support(User $user, Tenant $tenant): bool
    {
        return $user->is_active && $this->manage($user) && ! $tenant->trashed() && $tenant->isActive();
    }

    public function manageSettings(User $user, Tenant $tenant): bool
    {
        return ! $tenant->trashed()
            && $user->canAccessTenant($tenant)
            && $user->can(Permission::SettingsManage->value);
    }

    public function viewAny(User $user): bool
    {
        return $this->manage($user);
    }

    public function view(User $user, Tenant $tenant): bool
    {
        return $this->manage($user);
    }

    public function create(User $user): bool
    {
        return $this->manage($user);
    }

    public function update(User $user, Tenant $tenant): bool
    {
        return $this->manage($user);
    }

    public function delete(User $user, Tenant $tenant): bool
    {
        // Deleting a tenant is a soft delete so financial and historical
        // records are preserved (see AGENTS.md §6).
        return $this->manage($user);
    }

    public function deleteAny(User $user): bool
    {
        return $this->manage($user);
    }

    public function restore(User $user, Tenant $tenant): bool
    {
        return $this->manage($user);
    }

    public function restoreAny(User $user): bool
    {
        return $this->manage($user);
    }

    public function forceDelete(User $user, Tenant $tenant): bool
    {
        return $this->manage($user) && ! $tenant->users()->exists()
            && ! SupportSession::query()->whereBelongsTo($tenant)->exists();
    }

    public function forceDeleteAny(User $user): bool
    {
        return $this->manage($user);
    }

    private function manage(User $user): bool
    {
        return $user->isMaster() && $user->can(Permission::TenantsManage->value);
    }
}
