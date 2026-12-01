<?php

namespace App\Services\Subscriptions;

use App\Models\Subscription;
use App\Models\Tenant;
use App\Support\Tenancy\TenantContext;
use Carbon\CarbonImmutable;

class TenantTrial
{
    public function allowsAccess(Tenant $tenant): bool
    {
        return $tenant->trial_ends_at === null || $tenant->isOnTrial() || $this->hasActiveSubscription($tenant);
    }

    public function hasActiveSubscription(Tenant $tenant): bool
    {
        $today = CarbonImmutable::now($tenant->timezone)->toDateString();

        return app(TenantContext::class)->run($tenant, fn (): bool => Subscription::query()
            ->whereNull('canceled_at')
            ->where('starts_on', '<=', $today)
            ->where('ends_on', '>', $today)
            ->exists());
    }
}
