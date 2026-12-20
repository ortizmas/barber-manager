<?php

namespace Tests\Feature\Filament;

use App\Actions\SubscriptionCheckouts\ManageSubscriptionCheckout;
use App\Actions\Subscriptions\CancelSubscription;
use App\Actions\Subscriptions\CreateSubscription;
use App\Enums\Permission;
use App\Enums\Role;
use App\Enums\SubscriptionCheckoutStatus;
use App\Filament\Resources\Subscriptions\Pages\ListSubscriptions;
use App\Models\Plan;
use App\Models\Subscription;
use App\Models\SubscriptionCheckout;
use App\Models\Tenant;
use App\Models\User;
use App\Support\Tenancy\TenantContext;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class SubscriptionCheckoutTest extends TestCase
{
    use RefreshDatabase;
    use UpdatesLivewirePage;

    private Tenant $tenant;

    private Subscription $subscription;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolePermissionSeeder::class);
        $this->actingAs(User::factory()->create()->assignRole(Role::Master->value));
        $this->tenant = Tenant::factory()->create();
        $plan = Plan::query()->create([
            'code' => 'mensal', 'name' => 'Mensal', 'price' => '63.27', 'billing_interval' => 'monthly',
        ]);
        $this->subscription = $this->subscriptionFor($this->tenant, $plan->id);
        config(['stripe.checkout_enabled' => true, 'stripe.live_mode' => false, 'stripe.secret' => 'sk_test_contractfixture']);
        Http::preventStrayRequests();
    }

    public function test_master_generates_a_hosted_link_and_confirms_only_through_the_gateway(): void
    {
        $reference = null;
        Http::fake(function (Request $request) use (&$reference) {
            if ($request->method() === 'GET') {
                return Http::response($this->response($request, [
                    'client_reference_id' => $reference, 'status' => 'complete', 'payment_status' => 'paid', 'url' => null,
                ]));
            }

            $reference = $request['client_reference_id'];

            return Http::response($this->response($request));
        });
        $page = $this->get('/admin/assinaturas')->assertOk()->assertSee('Gerar link Stripe');
        $this->updatePage($page, ListSubscriptions::class, [], 'mountAction', [
            'createCheckout', [], ['table' => true, 'recordKey' => (string) $this->subscription->id],
        ])->assertOk();
        $record = $this->checkout();
        $this->assertSame(SubscriptionCheckoutStatus::Open, $record->status);
        $this->assertSame(6327, $record->amount_minor);
        $this->assertStringStartsWith('https://checkout.stripe.com/', $record->checkout_url);
        $this->assertNotSame($record->checkout_url, DB::table('subscription_checkouts')->where('id', $record->id)->value('checkout_url'));
        $this->get('/admin/assinaturas')->assertOk()->assertSee('Abrir link Stripe')->assertSee('Aguardando pagamento');

        Http::assertSent(fn (Request $request): bool => $request->url() === 'https://api.stripe.com/v1/checkout/sessions'
            && $request->hasHeader('Authorization', 'Bearer sk_test_contractfixture')
            && $request->hasHeader('Idempotency-Key', $record->reference)
            && $request['mode'] === 'payment'
            && $request['allowed_payment_method_types'] === ['card']
            && ! isset($request['payment_method_types'])
            && $request['line_items'][0]['price_data']['unit_amount'] === 6327
            && $request['line_items'][0]['price_data']['currency'] === 'brl');

        $this->get('/pagamento-assinatura/retorno?status=paid')->assertOk()->assertSee('verifica o status');
        $this->assertNull($record->refresh()->confirmed_at);

        $paid = app(ManageSubscriptionCheckout::class)->refresh($this->subscription);
        $this->assertSame(SubscriptionCheckoutStatus::Paid, $paid->status);
        $this->assertNotNull($paid->confirmed_at);
        $this->assertNull($paid->checkout_url);
        $this->assertSame($record->id, app(ManageSubscriptionCheckout::class)->create($this->subscription)->id);
        $this->assertDatabaseCount('subscription_checkouts', 1);
    }

    public function test_retries_a_timeout_with_the_same_key_and_does_not_accept_a_different_amount(): void
    {
        $attempts = 0;
        Http::fake(function (Request $request) use (&$attempts) {
            return match (++$attempts) {
                1 => throw new ConnectionException('Tempo excedido'),
                2 => Http::response($this->response($request, ['amount_total' => 1])),
                default => Http::response($this->response($request)),
            };
        });
        $action = app(ManageSubscriptionCheckout::class);
        $this->assertInvalid(fn () => $action->create($this->subscription));
        $pending = $this->checkout();
        $this->assertSame(SubscriptionCheckoutStatus::Creating, $pending->status);

        $this->assertInvalid(fn () => $action->create($this->subscription));
        $this->assertNull($pending->refresh()->gateway_session_id);
        Http::assertSent(fn (Request $request): bool => $request->hasHeader('Idempotency-Key', $pending->reference));

        $this->assertSame($pending->id, $action->create($this->subscription)->id);
        Http::assertSent(fn (Request $request): bool => $request->hasHeader('Idempotency-Key', $pending->reference));
        $this->assertDatabaseCount('subscription_checkouts', 1);
    }

    public function test_discards_a_first_attempt_refused_by_the_gateway_and_retries_with_a_new_key(): void
    {
        $keys = [];
        Http::fake(function (Request $request) use (&$keys) {
            $keys[] = $request->header('Idempotency-Key')[0];

            return count($keys) === 1
                ? Http::response(['error' => ['type' => 'invalid_request_error', 'param' => 'payment_method_types', 'message' => 'Recusado.']], 400)
                : Http::response($this->response($request));
        });

        $action = app(ManageSubscriptionCheckout::class);
        $this->assertInvalid(fn () => $action->create($this->subscription));
        $this->assertDatabaseCount('subscription_checkouts', 0);

        $checkout = $action->create($this->subscription);
        $this->assertSame(SubscriptionCheckoutStatus::Open, $checkout->status);
        $this->assertNotSame($keys[0], $keys[1]);
        $this->assertSame($checkout->reference, $keys[1]);
        $this->assertDatabaseCount('subscription_checkouts', 1);
    }

    public function test_keeps_a_retried_attempt_when_the_gateway_reports_an_idempotency_conflict(): void
    {
        $attempts = 0;
        Http::fake(function () use (&$attempts) {
            return ++$attempts === 1
                ? throw new ConnectionException('Tempo excedido')
                : Http::response(['error' => ['type' => 'idempotency_error', 'message' => 'Parâmetros diferentes.']], 400);
        });

        $action = app(ManageSubscriptionCheckout::class);
        $this->assertInvalid(fn () => $action->create($this->subscription));
        $this->assertInvalid(fn () => $action->create($this->subscription));
        $this->assertSame(SubscriptionCheckoutStatus::Creating, $this->checkout()->status);
    }

    public function test_reconciles_an_unknown_session_after_the_retry_window(): void
    {
        $reference = null;
        $reads = 0;
        Http::fake(function (Request $request) use (&$reference, &$reads) {
            if ($request->method() === 'POST') {
                $reference = $request['client_reference_id'];

                throw new ConnectionException('Tempo excedido');
            }

            return Http::response($this->response($request, [
                'client_reference_id' => ++$reads === 1 ? (string) Str::uuid() : $reference,
            ]));
        });

        $action = app(ManageSubscriptionCheckout::class);
        $this->assertInvalid(fn () => $action->create($this->subscription));
        $this->travel(24)->hours();
        $this->assertInvalid(fn () => $action->create($this->subscription));
        $this->assertInvalid(fn () => $action->recover($this->subscription, 'cs_live_checkout1'));
        $this->assertInvalid(fn () => $action->recover($this->subscription, 'cs_test_checkout1'));
        $recovered = $action->recover($this->subscription, 'cs_test_checkout1');
        $this->assertSame(SubscriptionCheckoutStatus::Open, $recovered->status);
        Http::assertSentCount(2);
        $this->assertDatabaseCount('subscription_checkouts', 1);
    }

    public function test_only_creates_a_second_link_after_the_first_is_confirmed_expired(): void
    {
        $action = app(ManageSubscriptionCheckout::class);
        $reference = null;
        Http::fake(function (Request $request) use (&$reference) {
            if (str_ends_with($request->url(), '/expire')) {
                return Http::response($this->response($request, [
                    'client_reference_id' => $reference, 'status' => 'expired', 'url' => null,
                ]));
            }

            $id = $reference === null ? 'cs_test_checkout1' : 'cs_test_checkout2';
            $reference = $request['client_reference_id'];

            return Http::response($this->response($request, ['id' => $id]));
        });
        $open = $action->create($this->subscription);
        $this->assertSame($open->id, $action->create($this->subscription)->id);
        $this->assertInvalid(fn () => app(CancelSubscription::class)->handle($this->subscription, 'Teste'), 'reason');

        $this->assertSame(SubscriptionCheckoutStatus::Expired, $action->expire($this->subscription)->status);
        Http::assertSent(fn (Request $request): bool => $request->url() === 'https://api.stripe.com/v1/checkout/sessions/cs_test_checkout1/expire');

        $new = $action->create($this->subscription);
        $this->assertNotSame($open->reference, $new->reference);
        $this->assertDatabaseCount('subscription_checkouts', 2);
    }

    public function test_rejects_company_actors_and_cross_tenant_checkout_links(): void
    {
        Http::fake(fn (Request $request) => Http::response($this->response($request)));
        $other = Tenant::factory()->create();
        $otherSubscription = $this->subscriptionFor($other, $this->subscription->plan_id);
        $checkout = app(ManageSubscriptionCheckout::class)->create($this->subscription);

        try {
            DB::transaction(fn () => DB::table('subscription_checkouts')->where('id', $checkout->id)
                ->update(['subscription_id' => $otherSubscription->id]));
            self::fail('O PostgreSQL aceitou uma assinatura de outra empresa.');
        } catch (QueryException $exception) {
            $this->assertSame('23503', $exception->getCode());
        }

        $this->assertSame(0, app(TenantContext::class)->run($other, fn () => SubscriptionCheckout::query()->count()));
        $owner = User::factory()->forTenant($other)->create()->assignRole(Role::Owner->value);
        $owner->givePermissionTo(Permission::SubscriptionsManage->value);
        $this->actingAs($owner)->get('/admin/assinaturas')->assertForbidden();
        $this->expectException(AuthorizationException::class);
        app(ManageSubscriptionCheckout::class)->refresh($this->subscription);
    }

    public function test_disabled_or_mismatched_mode_does_not_contact_the_provider(): void
    {
        Http::fake();
        config(['stripe.secret' => 'sk_live_contractfixture']);
        $this->assertInvalid(fn () => app(ManageSubscriptionCheckout::class)->create($this->subscription));
        $this->assertDatabaseEmpty('subscription_checkouts');
        Http::assertNothingSent();
    }

    private function response(Request $request, array $overrides = []): array
    {
        return $overrides + [
            'id' => 'cs_test_checkout1', 'object' => 'checkout.session', 'mode' => 'payment',
            'livemode' => false, 'client_reference_id' => $request->data()['client_reference_id'] ?? null,
            'amount_total' => 6327, 'currency' => 'brl', 'status' => 'open', 'payment_status' => 'unpaid',
            'url' => 'https://checkout.stripe.com/c/pay/cs_test_checkout1', 'expires_at' => now()->addDay()->timestamp,
        ];
    }

    private function checkout(): SubscriptionCheckout
    {
        return app(TenantContext::class)->run($this->tenant, fn () => SubscriptionCheckout::query()->sole());
    }

    private function subscriptionFor(Tenant $tenant, int $planId): Subscription
    {
        return app(CreateSubscription::class)->handle([
            'tenant_id' => $tenant->id, 'plan_id' => $planId,
        ], (string) Str::uuid());
    }

    private function assertInvalid(\Closure $call, string $field = 'checkout'): void
    {
        try {
            $call();
            self::fail('A operação deveria ser rejeitada.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey($field, $exception->errors());
        }
    }
}
