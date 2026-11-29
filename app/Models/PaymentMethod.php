<?php

namespace App\Models;

use App\Enums\PaymentMethodType;
use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['name', 'type', 'description', 'is_active'])]
class PaymentMethod extends Model
{
    use BelongsToTenant;

    protected function casts(): array
    {
        return ['type' => PaymentMethodType::class, 'is_active' => 'boolean'];
    }
}
