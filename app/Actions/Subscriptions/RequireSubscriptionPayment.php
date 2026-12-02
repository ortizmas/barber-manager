<?php

namespace App\Actions\Subscriptions;

use App\Enums\SubscriptionStatus;
use App\Models\Subscription;
use App\Support\Tenancy\TenantContext;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class RequireSubscriptionPayment
{
    public function handle(Subscription $subscription): Subscription
    {
        Gate::authorize('manageCheckout', $subscription);
        $tenant = $subscription->tenant;

        return app(TenantContext::class)->run($tenant, fn (): Subscription => DB::transaction(function () use ($subscription, $tenant): Subscription {
            $record = Subscription::query()->lockForUpdate()->findOrFail($subscription->id);
            if ($record->payment_due_on !== null) {
                return $record;
            }

            if (! in_array($record->status(), [SubscriptionStatus::Active, SubscriptionStatus::Scheduled], true)) {
                throw ValidationException::withMessages(['payment' => 'Selecione uma assinatura vigente ou programada.']);
            }

            if ($record->currency !== 'BRL' || ! self::supportsAmount($record->price)) {
                throw ValidationException::withMessages(['payment' => 'O controle exige um preço entre R$ 0,50 e R$ 999.999,99 em BRL.']);
            }

            $today = CarbonImmutable::now($tenant->timezone)->startOfDay();
            $start = CarbonImmutable::parse($record->starts_on->toDateString(), $tenant->timezone);
            $end = CarbonImmutable::parse($record->ends_on->toDateString(), $tenant->timezone);
            $record->forceFill(self::attributes($today->max($start), $end))->saveOrFail();

            return $record;
        }));
    }

    public static function supportsAmount(string $amount): bool
    {
        $price = BigDecimal::of($amount);

        return $price->isGreaterThanOrEqualTo('0.50') && $price->isLessThanOrEqualTo('999999.99');
    }

    public static function attributes(CarbonImmutable $start, CarbonImmutable $end): array
    {
        $graceDays = max(0, min(365, (int) config('stripe.payment_grace_days')));

        return [
            'payment_due_on' => $start->addDays($graceDays)->min($end)->toDateString(),
            'payment_required_at' => now('UTC'),
            'payment_required_by' => Auth::id(),
        ];
    }
}
