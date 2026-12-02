<?php

namespace App\Models;

use App\Enums\PlanBillingInterval;
use App\Enums\PlanChangeTiming;
use App\Enums\SubscriptionCheckoutStatus;
use App\Enums\SubscriptionStatus;
use App\Support\Tenancy\BelongsToTenant;
use App\Support\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

#[Fillable(['plan_id', 'plan_name', 'billing_interval', 'price', 'currency', 'starts_on', 'ends_on', 'request_id', 'created_by', 'payment_due_on', 'payment_required_by', 'payment_required_at'])]
class Subscription extends Model
{
    use BelongsToTenant;

    protected function casts(): array
    {
        return [
            'billing_interval' => PlanBillingInterval::class,
            'price' => 'decimal:2',
            'starts_on' => 'immutable_date',
            'ends_on' => 'immutable_date',
            'payment_due_on' => 'immutable_date',
            'payment_required_at' => 'immutable_datetime',
            'canceled_on' => 'immutable_date',
            'canceled_at' => 'immutable_datetime',
        ];
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class)->withTrashed();
    }

    public function plan(): BelongsTo
    {
        return $this->belongsTo(Plan::class);
    }

    public function checkouts(): HasMany
    {
        return $this->hasMany(SubscriptionCheckout::class);
    }

    public function confirmedPayments(): HasMany
    {
        return $this->checkouts()->where('live_mode', true)
            ->where('status', SubscriptionCheckoutStatus::Paid->value)->whereNotNull('confirmed_at');
    }

    public function planChanges(): HasMany
    {
        return $this->hasMany(SubscriptionPlanChange::class, 'source_subscription_id');
    }

    public function immediatePlanChange(): HasOne
    {
        return $this->hasOne(SubscriptionPlanChange::class, 'source_subscription_id')
            ->where('timing', PlanChangeTiming::Immediate->value);
    }

    public function incomingPlanChange(): HasOne
    {
        return $this->hasOne(SubscriptionPlanChange::class, 'replacement_subscription_id');
    }

    #[Scope]
    protected function applicableOn(Builder $query, string $date): void
    {
        $query->where('starts_on', '<=', $date)
            ->where(fn (Builder $query) => $query->whereNull('canceled_on')->orWhereColumn('canceled_on', '>=', 'starts_on'))
            ->orderByRaw('(canceled_at IS NULL AND ends_on > ?) DESC', [$date])
            ->orderByDesc('starts_on')->orderByDesc('id');
    }

    public function status(): SubscriptionStatus
    {
        $today = CarbonImmutable::now($this->tenant->timezone)->toDateString();

        return match (true) {
            $this->canceled_at !== null => ($this->immediate_plan_change_exists
                ?? app(TenantContext::class)->run($this->tenant, fn (): bool => $this->immediatePlanChange()->exists()))
                ? SubscriptionStatus::Replaced : SubscriptionStatus::Canceled,
            $today < $this->starts_on->toDateString() => SubscriptionStatus::Scheduled,
            $today >= $this->ends_on->toDateString() => SubscriptionStatus::Expired,
            default => SubscriptionStatus::Active,
        };
    }
}
