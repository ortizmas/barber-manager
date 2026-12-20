<?php

namespace App\Actions\SubscriptionCheckouts;

use App\Enums\SubscriptionCheckoutStatus;
use App\Enums\SubscriptionStatus;
use App\Models\Subscription;
use App\Models\SubscriptionCheckout;
use App\Services\Payments\StripeCheckout;
use App\Services\Payments\StripeRequestRejected;
use App\Support\Tenancy\TenantContext;
use Brick\Math\BigDecimal;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class ManageSubscriptionCheckout
{
    public function __construct(private StripeCheckout $gateway, private UpdateSubscriptionCheckout $update) {}

    public function create(Subscription $subscription): SubscriptionCheckout
    {
        Gate::authorize('manageCheckout', $subscription);

        if (! $this->gateway->isEnabled()) {
            throw ValidationException::withMessages(['checkout' => 'O gateway está desativado ou sem configuração válida.']);
        }

        return app(TenantContext::class)->run($subscription->tenant, function () use ($subscription): SubscriptionCheckout {
            [$record, $checkout] = DB::transaction(function () use ($subscription): array {
                $record = Subscription::query()->lockForUpdate()->findOrFail($subscription->id);
                if (! in_array($record->status(), [SubscriptionStatus::Active, SubscriptionStatus::Scheduled], true) || ! $record->tenant->isActive()) {
                    throw ValidationException::withMessages(['checkout' => 'A assinatura ou empresa está indisponível para cobrança.']);
                }

                $existing = $record->checkouts()->where('live_mode', (bool) config('stripe.live_mode'))->where('status', '!=', SubscriptionCheckoutStatus::Expired->value)->first();
                if ($existing !== null) {
                    return [$record, $existing];
                }

                $amount = BigDecimal::of($record->price)->multipliedBy('100')->toInt();
                if ($record->currency !== 'BRL' || $amount < 50 || $amount > 99999999) {
                    throw ValidationException::withMessages(['checkout' => 'O Stripe Checkout aceita cobranças entre R$ 0,50 e R$ 999.999,99 neste fluxo.']);
                }

                return [$record, $record->checkouts()->create([
                    'created_by' => Auth::id(),
                    'reference' => (string) Str::uuid(),
                    'status' => SubscriptionCheckoutStatus::Creating,
                    'amount_minor' => $amount,
                    'currency' => $record->currency,
                    'live_mode' => (bool) config('stripe.live_mode'),
                ])];
            });

            if ($checkout->gateway_session_id !== null) {
                return $checkout;
            }

            if ($checkout->created_at->lte(now('UTC')->subHours(23))) {
                throw ValidationException::withMessages(['checkout' => 'A tentativa está sem confirmação. Confira a referência no Stripe antes de prosseguir.']);
            }

            try {
                return $this->update->handle($checkout, $this->gateway->create($record, $checkout));
            } catch (StripeRequestRejected $exception) {
                // First use of this reference was refused, so Stripe holds no session for it. Keeping the
                // attempt would pin its idempotency key to the refused parameters for 24 hours.
                if ($checkout->wasRecentlyCreated) {
                    SubscriptionCheckout::query()->whereKey($checkout->id)
                        ->where('status', SubscriptionCheckoutStatus::Creating->value)
                        ->whereNull('gateway_session_id')->delete();
                }

                throw $exception;
            }
        });
    }

    public function refresh(Subscription $subscription): SubscriptionCheckout
    {
        Gate::authorize('manageCheckout', $subscription);

        return app(TenantContext::class)->run($subscription->tenant, function () use ($subscription): SubscriptionCheckout {
            $checkout = $this->knownCheckout($subscription);

            return $checkout->status->isFinal() ? $checkout : $this->update->handle($checkout, $this->gateway->retrieve($checkout));
        });
    }

    public function recover(Subscription $subscription, string $sessionId): SubscriptionCheckout
    {
        Gate::authorize('manageCheckout', $subscription);

        return app(TenantContext::class)->run($subscription->tenant, function () use ($subscription, $sessionId): SubscriptionCheckout {
            $checkout = $subscription->checkouts()->where('live_mode', (bool) config('stripe.live_mode'))->latest('id')->first();
            if ($checkout?->status !== SubscriptionCheckoutStatus::Creating) {
                throw ValidationException::withMessages(['checkout' => 'Nenhuma tentativa sem confirmação foi localizada.']);
            }

            return $this->update->handle($checkout, $this->gateway->retrieve($checkout, trim($sessionId)));
        });
    }

    public function expire(Subscription $subscription): SubscriptionCheckout
    {
        Gate::authorize('manageCheckout', $subscription);

        return app(TenantContext::class)->run($subscription->tenant, function () use ($subscription): SubscriptionCheckout {
            $checkout = $this->knownCheckout($subscription);
            if ($checkout->status === SubscriptionCheckoutStatus::Expired) {
                return $checkout;
            }
            if ($checkout->status !== SubscriptionCheckoutStatus::Open) {
                throw ValidationException::withMessages(['checkout' => 'Somente links abertos podem ser expirados.']);
            }

            return $this->update->handle($checkout, $this->gateway->expire($checkout));
        });
    }

    private function knownCheckout(Subscription $subscription): SubscriptionCheckout
    {
        $checkout = $subscription->checkouts()->where('live_mode', (bool) config('stripe.live_mode'))->latest('id')->first();
        if ($checkout?->gateway_session_id === null) {
            throw ValidationException::withMessages(['checkout' => 'Nenhum link confirmado pelo gateway foi localizado.']);
        }

        return $checkout;
    }
}
