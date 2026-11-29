<?php

namespace App\Policies;

use App\Models\FinancialEntry;
use App\Models\InventoryOrder;
use App\Models\StockMovement;
use App\Models\User;
use Illuminate\Support\Facades\Gate;

class InventoryOrderPolicy
{
    public function viewAny(User $user): bool
    {
        return Gate::forUser($user)->allows('viewAny', StockMovement::class)
            && Gate::forUser($user)->allows('viewAny', FinancialEntry::class);
    }

    public function view(User $user, InventoryOrder $order): bool
    {
        return $order->tenant_id === $user->tenant_id && $this->viewAny($user);
    }

    public function create(User $user): bool
    {
        return $this->viewAny($user)
            && Gate::forUser($user)->allows('create', StockMovement::class)
            && Gate::forUser($user)->allows('create', FinancialEntry::class);
    }
}
