<?php

namespace App\Policies;

use App\Enums\Permission;
use App\Models\Branch;
use App\Models\User;

/**
 * Authorization for branch (unidade) management.
 *
 * Two actors may manage branches:
 *  - platform administrators (master users), from the master panel;
 *  - tenant users holding `branches.manage`, from their own company.
 *
 * A tenant user may only ever act on branches of their own company; a master
 * user is not bound to a company and may act on any branch. This is enforced
 * here, in the backend, independently of the panel that renders the action.
 *
 * Branches are never hard deleted — they are soft deleted, preserving the
 * historical records that reference them.
 */
class BranchPolicy
{
    public function viewAny(User $user): bool
    {
        return $this->canView($user);
    }

    public function view(User $user, Branch $branch): bool
    {
        return $this->canView($user) && $this->sameScope($user, $branch);
    }

    public function create(User $user): bool
    {
        return $this->canManage($user);
    }

    public function update(User $user, Branch $branch): bool
    {
        return $this->canManage($user) && $this->sameScope($user, $branch);
    }

    public function delete(User $user, Branch $branch): bool
    {
        return $this->canManage($user) && $this->sameScope($user, $branch);
    }

    public function deleteAny(User $user): bool
    {
        return $this->canManage($user);
    }

    public function restore(User $user, Branch $branch): bool
    {
        return $this->canManage($user) && $this->sameScope($user, $branch);
    }

    public function restoreAny(User $user): bool
    {
        return $this->canManage($user);
    }

    private function canView(User $user): bool
    {
        return $user->is_active && ($user->isMaster()
            || ($user->tenant_id !== null && $user->can(Permission::BranchesView->value)));
    }

    private function canManage(User $user): bool
    {
        return $user->is_active && ($user->isMaster()
            || ($user->tenant_id !== null && $user->can(Permission::BranchesManage->value)));
    }

    /**
     * A tenant user is restricted to branches of their own company. Master
     * users are not bound to a company and may act on any branch.
     */
    private function sameScope(User $user, Branch $branch): bool
    {
        if ($user->isMaster()) {
            return true;
        }

        return $branch->tenant_id !== null && $branch->tenant_id === $user->tenant_id;
    }
}
