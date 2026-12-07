<?php

namespace App\Policies;

use App\Enums\Permission;
use App\Models\User;

/**
 * Authorization for user management.
 *
 * Two actors may manage users:
 *  - platform administrators (master users), from the master panel;
 *  - tenant users holding the `users.manage` permission, from their own tenant.
 *
 * A tenant user may only ever act on users of their own tenant; a master user
 * may act on any user. This is enforced here, in the backend, independently of
 * the panel that renders the action.
 *
 * Users are never deleted — they are deactivated (`is_active`), preserving the
 * audit trail. Therefore no `delete` ability is granted.
 */
class UserPolicy
{
    public function viewAny(User $user): bool
    {
        return $this->canManage($user);
    }

    public function view(User $user, User $model): bool
    {
        return $this->canManage($user) && $this->sameScope($user, $model);
    }

    public function create(User $user): bool
    {
        return $this->canManage($user);
    }

    public function update(User $user, User $model): bool
    {
        return $this->canManage($user) && $this->sameScope($user, $model);
    }

    private function canManage(User $user): bool
    {
        return $user->is_active && ($user->isMaster()
            || ($user->tenant_id !== null && $user->can(Permission::UsersManage->value)));
    }

    /**
     * A tenant user is restricted to users of their own tenant. Master users
     * are not bound to a tenant and may act on any user.
     */
    private function sameScope(User $user, User $model): bool
    {
        if ($user->isMaster()) {
            return true;
        }

        return $model->tenant_id !== null && $model->tenant_id === $user->tenant_id;
    }
}
