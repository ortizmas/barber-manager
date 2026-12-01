<?php

namespace App\Models;

use App\Enums\PlanChangeTiming;
use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['source_subscription_id', 'replacement_subscription_id', 'created_by', 'request_id', 'timing', 'reason'])]
class SubscriptionPlanChange extends Model
{
    use BelongsToTenant;

    protected function casts(): array
    {
        return ['timing' => PlanChangeTiming::class];
    }

    public function replacement(): BelongsTo
    {
        return $this->belongsTo(Subscription::class, 'replacement_subscription_id');
    }

    public function source(): BelongsTo
    {
        return $this->belongsTo(Subscription::class, 'source_subscription_id');
    }
}
