<?php

namespace App\Models;

use App\Enums\PlanBillingInterval;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['code', 'name', 'description', 'billing_interval', 'price', 'is_active'])]
class Plan extends Model
{
    public const CURRENCY = 'BRL';

    protected function casts(): array
    {
        return [
            'billing_interval' => PlanBillingInterval::class,
            'price' => 'decimal:2',
            'is_active' => 'boolean',
        ];
    }
}
