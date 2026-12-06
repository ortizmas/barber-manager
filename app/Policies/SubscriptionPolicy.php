<?php

namespace App\Policies;

use App\Enums\Permission;
use App\Models\Subscription;
use App\Models\User;

class SubscriptionPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->isMaster() && $user->is_active && $user->can(Permission::SubscriptionsManage->value);
    }

    public function view(User $user, Subscription $subscription): bool
    {
        return $this->viewAny($user);
    }

    public function create(User $user): bool
    {
        return $this->viewAny($user);
    }

    public function manageCheckout(User $user, Subscription $subscription): bool
    {
        return $this->view($user, $subscription);
    }

    public function changePlan(User $user, Subscription $subscription): bool
    {
        return $this->viewAny($user);
    }

    public function reactivate(User $user, Subscription $subscription): bool
    {
        return $this->view($user, $subscription);
    }

    public function cancel(User $user, Subscription $subscription): bool
    {
        return $this->viewAny($user);
    }
}
