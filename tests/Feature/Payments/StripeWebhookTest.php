<?php

namespace Tests\Feature\Payments;

use App\Enums\SubscriptionCheckoutStatus;
use App\Models\Plan;
use App\Models\Subscription;
use App\Models\SubscriptionCheckout;
use App\Models\Tenant;
use App\Models\User;
use App\Support\Tenancy\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class StripeWebhookTest extends TestCase
{
    use RefreshDatabase;

    private const SECRET = 'whsec_webhookfixture';

    protected function setUp(): void
    {
        parent::setUp();
        config(['stripe.webhook_secret' => self::SECRET, 'stripe.live_mode' => false]);
        Http::preventStrayRequests();
    }

    public function test_signed_events_recover_pending_checkouts_and_are_idempotent(): void
    {
        $checkout = $this->checkout();
        $event = $this->event($checkout);
        $this->deliver($event)->assertNoContent();
        $this->assertSame(SubscriptionCheckoutStatus::Paid, $checkout->refresh()->status);
        $this->assertSame('cs_test_valid1', $checkout->gateway_session_id);
        $firstConfirmed = $checkout->confirmed_at;

        $this->travel(2)->minutes();
        $this->deliver($event)->assertNoContent();
        $this->deliver($this->event($checkout, 'checkout.session.completed', ['payment_status' => 'unpaid']))->assertNoContent();
        $this->assertEquals($firstConfirmed, $checkout->refresh()->confirmed_at);
        $this->assertSame(SubscriptionCheckoutStatus::Paid, $checkout->status);
        $this->assertDatabaseCount('stripe_webhook_receipts', 2);
        $this->assertDatabaseHas('stripe_webhook_receipts', [
            'tenant_id' => $checkout->tenant_id, 'subscription_checkout_id' => $checkout->id, 'event_id' => $event['id'],
        ]);
    }

    public function test_applies_expiration_and_async_payment(): void
    {
        $one = $this->checkout();
        $two = $this->checkout();
        $this->deliver($this->event($one, 'checkout.session.expired', [
            'status' => 'expired', 'payment_status' => 'unpaid',
        ]))->assertNoContent();
        $this->assertSame(SubscriptionCheckoutStatus::Expired, $one->refresh()->status);

        $this->deliver($this->event($two, 'checkout.session.completed', [
            'id' => 'cs_test_valid2', 'payment_status' => 'unpaid',
        ]))->assertNoContent();
        $this->assertSame(SubscriptionCheckoutStatus::Processing, $two->refresh()->status);
        $this->deliver($this->event($two, 'checkout.session.async_payment_succeeded', ['id' => 'cs_test_valid2']))->assertNoContent();
        $this->assertSame(SubscriptionCheckoutStatus::Paid, $two->refresh()->status);
        $this->assertNull($one->confirmed_at);
        $this->assertDatabaseCount('stripe_webhook_receipts', 3);
    }

    public function test_rejects_stale_invalid_and_tampered_signatures_without_writing(): void
    {
        $this->freezeTime();
        $checkout = $this->checkout();
        $event = $this->event($checkout);
        $this->deliver($event, timestamp: now()->timestamp - 301)->assertBadRequest();
        $this->deliver($event, timestamp: now()->timestamp + 301)->assertBadRequest();
        $this->deliver($event, secret: 'whsec_wrong')->assertBadRequest();

        $json = json_encode($event, JSON_THROW_ON_ERROR);
        $t = now()->timestamp;
        $this->call('POST', '/webhooks/stripe', [], [], [], [
            'CONTENT_TYPE' => 'application/json', 'HTTP_STRIPE_SIGNATURE' => $this->signature($json, $t, self::SECRET),
        ], $json."\n")->assertBadRequest();

        config(['stripe.webhook_secret' => null]);
        $this->deliver($event)->assertStatus(503);
        $this->assertDatabaseEmpty('stripe_webhook_receipts');
        $this->assertSame(SubscriptionCheckoutStatus::Creating, $checkout->refresh()->status);
    }

    public function test_checkouts_are_isolated_and_mismatched_events_roll_back_the_receipt(): void
    {
        $one = $this->checkout();
        $two = $this->checkout();
        $event = $this->event($one);
        $event['data']['object']['amount_total'] = 100;
        $this->deliver($event)->assertUnprocessable();
        $this->assertDatabaseEmpty('stripe_webhook_receipts');

        $event['data']['object']['amount_total'] = 5000;
        $this->deliver($event)->assertNoContent();
        $this->assertSame(SubscriptionCheckoutStatus::Paid, $one->refresh()->status);
        $this->assertSame(SubscriptionCheckoutStatus::Creating, $two->refresh()->status);

        $this->deliver($this->event($two, session: ['client_reference_id' => (string) Str::uuid()]))->assertNoContent();
        $this->deliver($this->event($two, type: 'payment_intent.succeeded'))->assertNoContent();
        $wrong = $this->event($two);
        $wrong['livemode'] = true;
        $this->deliver($wrong)->assertNoContent();
        $this->assertDatabaseCount('stripe_webhook_receipts', 1);
        $this->assertSame(SubscriptionCheckoutStatus::Creating, $two->refresh()->status);
    }

    private function checkout(): SubscriptionCheckout
    {
        $tenant = Tenant::factory()->create();
        $actor = User::factory()->create();
        $plan = Plan::query()->firstOrCreate(['code' => 'webhook-fixture'], [
            'name' => 'Base', 'billing_interval' => 'monthly', 'price' => '50.00',
        ]);

        return app(TenantContext::class)->run($tenant, function () use ($actor, $plan): SubscriptionCheckout {
            $subscription = Subscription::query()->create([
                'plan_id' => $plan->id, 'plan_name' => $plan->name, 'billing_interval' => 'monthly',
                'price' => '50.00', 'currency' => 'BRL', 'starts_on' => '2026-12-01', 'ends_on' => '2027-01-01',
                'request_id' => (string) Str::uuid(), 'created_by' => $actor->id,
            ]);

            return $subscription->checkouts()->create([
                'created_by' => $actor->id, 'reference' => (string) Str::uuid(), 'status' => SubscriptionCheckoutStatus::Creating,
                'amount_minor' => 5000, 'currency' => 'BRL', 'live_mode' => false,
            ]);
        });
    }

    private function event(SubscriptionCheckout $checkout, string $type = 'checkout.session.completed', array $session = []): array
    {
        return [
            'id' => 'evt_'.Str::random(22), 'type' => $type, 'object' => 'event', 'livemode' => false,
            'data' => ['object' => $session + [
                'id' => 'cs_test_valid1', 'object' => 'checkout.session', 'mode' => 'payment', 'livemode' => false,
                'client_reference_id' => $checkout->reference, 'amount_total' => 5000, 'currency' => 'brl',
                'expires_at' => now()->addHour()->timestamp, 'status' => 'complete', 'payment_status' => 'paid', 'url' => null,
            ]],
        ];
    }

    private function deliver(array $event, ?int $timestamp = null, string $secret = self::SECRET): TestResponse
    {
        $payload = json_encode($event, JSON_THROW_ON_ERROR);
        $timestamp ??= now()->timestamp;

        return $this->call('POST', '/webhooks/stripe', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_STRIPE_SIGNATURE' => $this->signature($payload, $timestamp, $secret),
        ], $payload);
    }

    private function signature(string $payload, int $timestamp, string $secret): string
    {
        return 't='.$timestamp.',v1='.str_repeat('0', 64).',v1='.hash_hmac('sha256', $timestamp.'.'.$payload, $secret);
    }
}
