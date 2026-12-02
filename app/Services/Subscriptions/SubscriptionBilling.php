<?php

namespace App\Services\Subscriptions;

use App\Enums\SubscriptionBillingStatus;
use App\Models\Subscription;
use App\Models\Tenant;
use App\Support\Tenancy\TenantContext;
use Carbon\CarbonImmutable;

class SubscriptionBilling
{
    public function effectiveStatus(Tenant $tenant): SubscriptionBillingStatus
    {
        $today = CarbonImmutable::now($tenant->timezone)->toDateString();
        $subscription = app(TenantContext::class)->run($tenant, fn (): ?Subscription => Subscription::query()
            ->applicableOn($today)
            ->withExists('confirmedPayments')->first());

        if ($subscription?->payment_due_on === null) {
            return SubscriptionBillingStatus::Unmanaged;
        }

        if ($subscription->canceled_at !== null || $today >= $subscription->ends_on->toDateString()) {
            return SubscriptionBillingStatus::NoCurrentTerm;
        }

        return $this->status($subscription, $tenant);
    }

    public function allowsAccess(Tenant $tenant): bool
    {
        return $tenant->isOnTrial() || ! $this->effectiveStatus($tenant)->blocksAccess();
    }

    public function status(Subscription $subscription, ?Tenant $tenant = null): SubscriptionBillingStatus
    {
        if ($subscription->payment_due_on === null) {
            return SubscriptionBillingStatus::Unmanaged;
        }

        $tenant ??= $subscription->tenant;
        $paid = $subscription->confirmed_payments_exists
            ?? app(TenantContext::class)->run($tenant, fn (): bool => $subscription->confirmedPayments()->exists());

        if ($paid) {
            return SubscriptionBillingStatus::Paid;
        }

        return CarbonImmutable::now($tenant->timezone)->toDateString() >= $subscription->payment_due_on->toDateString()
            ? SubscriptionBillingStatus::Overdue
            : SubscriptionBillingStatus::Pending;
    }
}
