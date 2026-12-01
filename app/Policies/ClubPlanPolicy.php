<?php

namespace App\Policies;

use App\Models\ClubPlan;
use App\Models\LoyaltyProgram;
use App\Models\User;
use Illuminate\Support\Facades\Gate;

class ClubPlanPolicy
{
    public function viewAny(User $user): bool
    {
        return Gate::forUser($user)->allows('manage', LoyaltyProgram::class);
    }

    public function create(User $user): bool
    {
        return $this->viewAny($user);
    }

    public function view(User $user, ClubPlan $plan): bool
    {
        return $plan->tenant_id === $user->tenant_id && $this->viewAny($user);
    }

    public function update(User $user, ClubPlan $plan): bool
    {
        return $this->view($user, $plan);
    }
}
