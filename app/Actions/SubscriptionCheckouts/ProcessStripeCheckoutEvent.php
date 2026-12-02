<?php

namespace App\Actions\SubscriptionCheckouts;

use App\Enums\SubscriptionCheckoutStatus;
use App\Models\StripeWebhookReceipt;
use App\Models\SubscriptionCheckout;
use App\Models\Tenant;
use App\Services\Payments\StripeCheckout;
use App\Support\Tenancy\TenantContext;
use App\Support\Tenancy\TenantScope;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class ProcessStripeCheckoutEvent
{
    private const TYPES = [
        'checkout.session.completed',
        'checkout.session.async_payment_succeeded',
        'checkout.session.expired',
    ];

    public function __construct(private StripeCheckout $gateway, private UpdateSubscriptionCheckout $update) {}

    /** Receives an event after verification of its raw Stripe signature. */
    public function handle(array $event): void
    {
        $id = $event['id'] ?? null;
        $type = $event['type'] ?? null;
        $liveMode = $event['livemode'] ?? null;
        abort_unless(is_string($id) && strlen($id) <= 128 && preg_match('/\Aevt_[a-zA-Z0-9_]+\z/', $id)
            && is_string($type) && is_bool($liveMode) && ($event['object'] ?? null) === 'event', 400, 'Evento Stripe inválido.');

        if ($liveMode !== (bool) config('stripe.live_mode') || ! in_array($type, self::TYPES, true)) {
            return;
        }

        $body = data_get($event, 'data.object');
        abort_unless(is_array($body) && ($body['object'] ?? null) === 'checkout.session', 400, 'Sessão Stripe inválida.');
        $reference = $body['client_reference_id'] ?? null;
        if (! is_string($reference) || ! Str::isUuid($reference)) {
            return;
        }

        // A verified provider event has no authenticated tenant; the opaque local reference resolves it.
        $checkout = SubscriptionCheckout::withoutGlobalScope(TenantScope::class)
            ->where('reference', $reference)->where('live_mode', $liveMode)->first();
        if ($checkout === null) {
            return;
        }

        $tenant = Tenant::withTrashed()->findOrFail($checkout->tenant_id);
        app(TenantContext::class)->run($tenant, fn () => DB::transaction(function () use ($checkout, $liveMode, $id, $type, $body): void {
            $receipt = StripeWebhookReceipt::query()->createOrFirst(
                ['live_mode' => $liveMode, 'event_id' => $id],
                ['event_type' => $type, 'subscription_checkout_id' => $checkout->id],
            );
            if (! $receipt->wasRecentlyCreated) {
                return;
            }

            $attributes = $this->gateway->sessionAttributes($checkout, $body);
            $expected = match ($type) {
                'checkout.session.completed' => [SubscriptionCheckoutStatus::Processing, SubscriptionCheckoutStatus::Paid],
                'checkout.session.async_payment_succeeded' => [SubscriptionCheckoutStatus::Paid],
                'checkout.session.expired' => [SubscriptionCheckoutStatus::Expired],
            };
            abort_unless(in_array($attributes['status'], $expected, true), 422, 'Estado da sessão Stripe inválido.');
            $this->update->handle($checkout, $attributes);
        }, attempts: 3));
    }
}
