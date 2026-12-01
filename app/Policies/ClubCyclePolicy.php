<?php

namespace App\Policies;

use App\Models\ClubCycle;
use App\Models\FinancialEntry;
use App\Models\LoyaltyProgram;
use App\Models\User;
use Illuminate\Support\Facades\Gate;

class ClubCyclePolicy
{
    public function viewAny(User $user): bool
    {
        return Gate::forUser($user)->allows('manage', LoyaltyProgram::class)
            && Gate::forUser($user)->allows('viewAny', FinancialEntry::class);
    }

    public function view(User $user, ClubCycle $cycle): bool
    {
        return $cycle->tenant_id === $user->tenant_id && $this->viewAny($user);
    }

    public function create(User $user): bool
    {
        return $this->viewAny($user) && Gate::forUser($user)->allows('create', FinancialEntry::class);
    }
}
