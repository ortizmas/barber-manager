<?php

namespace App\Models;

use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['subscription_checkout_id', 'event_id', 'event_type', 'live_mode'])]
class StripeWebhookReceipt extends Model
{
    use BelongsToTenant;

    protected function casts(): array
    {
        return ['live_mode' => 'boolean'];
    }
}
