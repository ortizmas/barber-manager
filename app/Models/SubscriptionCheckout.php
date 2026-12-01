<?php

namespace App\Models;

use App\Enums\SubscriptionCheckoutStatus;
use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['subscription_id', 'created_by', 'reference', 'status', 'amount_minor', 'currency', 'live_mode'])]
#[Hidden(['checkout_url'])]
class SubscriptionCheckout extends Model
{
    use BelongsToTenant;

    protected function casts(): array
    {
        return [
            'status' => SubscriptionCheckoutStatus::class,
            'amount_minor' => 'integer',
            'live_mode' => 'boolean',
            'checkout_url' => 'encrypted',
            'expires_at' => 'immutable_datetime',
            'confirmed_at' => 'immutable_datetime',
        ];
    }
}
