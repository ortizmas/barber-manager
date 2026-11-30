<?php

namespace App\Models;

use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['is_enabled', 'points_per_transaction', 'reward_points', 'reward_name'])]
class LoyaltyProgram extends Model
{
    use BelongsToTenant;

    protected function casts(): array
    {
        return [
            'is_enabled' => 'boolean',
            'points_per_transaction' => 'integer',
            'reward_points' => 'integer',
        ];
    }
}
