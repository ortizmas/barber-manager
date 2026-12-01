<?php

namespace App\Actions\Subscriptions;

use App\Enums\SubscriptionCheckoutStatus;
use App\Models\Subscription;
use App\Support\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

class CancelSubscription
{
    public function handle(Subscription $subscription, string $reason): Subscription
    {
        Gate::authorize('cancel', $subscription);
        $reason = Validator::make(['reason' => trim($reason)], [
            'reason' => ['required', 'string', 'max:255', 'not_regex:/\x00/'],
        ], [], ['reason' => 'motivo'])->validate()['reason'];

        $tenant = $subscription->tenant;

        return app(TenantContext::class)->run($tenant, fn () => DB::transaction(function () use ($subscription, $tenant, $reason): Subscription {
            $record = Subscription::query()->lockForUpdate()->findOrFail($subscription->id);
            if ($record->canceled_at !== null) {
                if ($record->canceled_by === Auth::id() && $record->cancel_reason === $reason) {
                    return $record;
                }

                throw ValidationException::withMessages(['reason' => 'Esta assinatura já foi cancelada.']);
            }

            if ($record->checkouts()->whereIn('status', [
                SubscriptionCheckoutStatus::Creating->value,
                SubscriptionCheckoutStatus::Open->value,
                SubscriptionCheckoutStatus::Processing->value,
            ])->exists()) {
                throw ValidationException::withMessages(['reason' => 'Resolva o pagamento pendente ou expire o link antes de cancelar.']);
            }

            $now = CarbonImmutable::now('UTC');
            $today = $now->setTimezone($tenant->timezone)->toDateString();
            if ($today >= $record->ends_on->toDateString()) {
                throw ValidationException::withMessages(['reason' => 'Esta assinatura já encerrou a vigência.']);
            }

            $record->forceFill([
                'canceled_on' => $today,
                'canceled_at' => $now,
                'canceled_by' => Auth::id(),
                'cancel_reason' => $reason,
            ])->saveOrFail();

            return $record;
        }, attempts: 3));
    }
}
