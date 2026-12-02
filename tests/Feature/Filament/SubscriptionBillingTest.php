<?php

namespace Tests\Feature\Filament;

use App\Actions\Subscriptions\ChangeSubscriptionPlan;
use App\Actions\Subscriptions\CreateSubscription;
use App\Actions\Subscriptions\RequireSubscriptionPayment;
use App\Enums\Role;
use App\Enums\SubscriptionBillingStatus;
use App\Enums\SubscriptionCheckoutStatus;
use App\Enums\TenantStatus;
use App\Filament\Company\Resources\Customers\Pages\ListCustomers;
use App\Filament\Resources\Subscriptions\Pages\ListSubscriptions;
use App\Models\Plan;
use App\Models\Subscription;
use App\Models\Tenant;
use App\Models\User;
use App\Services\Subscriptions\SubscriptionBilling;
use App\Support\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class SubscriptionBillingTest extends TestCase
{
    use RefreshDatabase;
    use UpdatesLivewirePage;

    private User $master;

    private Tenant $tenant;

    private Plan $plan;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolePermissionSeeder::class);
        $this->travelTo(CarbonImmutable::parse('2026-12-07 02:00:00 UTC'));
        config(['stripe.payment_grace_days' => 3]);
        $this->tenant = Tenant::factory()->create(['timezone' => 'America/Manaus', 'public_booking_enabled' => true]);
        $this->master = User::factory()->create()->assignRole(Role::Master->value);
        $this->actingAs($this->master);
        $this->plan = Plan::query()->create([
            'code' => 'mensal', 'name' => 'Mensal', 'billing_interval' => 'monthly', 'price' => '50.00',
        ]);
    }

    public function test_blocks_at_local_deadline_and_restores_only_after_live_payment(): void
    {
        $subscription = $this->subscribe($this->tenant);
        $this->assertSame('2026-12-09', $subscription->payment_due_on->toDateString());
        $other = Tenant::factory()->create();
        $this->paid($this->subscribe($other), live: true);
        $owner = User::factory()->forTenant($this->tenant)->create()->assignRole(Role::Owner->value);
        $this->actingAs($owner);
        $this->travelTo(CarbonImmutable::parse('2026-12-09 03:59:59 UTC'));
        $page = $this->get($this->customersUrl())->assertOk();
        $this->get('/agendar/'.$this->tenant->slug)->assertOk();

        $this->travelTo(CarbonImmutable::parse('2026-12-09 04:00:00 UTC'));
        $this->get($this->customersUrl())->assertForbidden()->assertSee('A assinatura requer regularização');
        $this->updatePage($page, ListCustomers::class, ['tableSearch' => 'Cliente'])->assertForbidden();
        $this->get('/agendar/'.$this->tenant->slug)->assertNotFound();
        $this->assertSame(TenantStatus::Active, $this->tenant->refresh()->status);

        $this->paid($subscription, live: false);
        $this->get($this->customersUrl())->assertForbidden();
        $this->paid($subscription, live: true);
        $this->get($this->customersUrl())->assertOk();
        $this->get('/agendar/'.$this->tenant->slug)->assertOk();
    }

    public function test_master_enables_payment_control_for_existing_contract_and_can_view_its_status(): void
    {
        $subscription = $this->subscribe($this->tenant, requirePayment: false);
        $this->travelTo(CarbonImmutable::parse('2026-12-13 12:00:00 UTC'));
        $page = $this->get('/admin/assinaturas')->assertOk()->assertSee('Controle desativado')->assertSee('Exigir pagamento');
        $modal = $this->updatePage($page, ListSubscriptions::class, [], 'mountAction', [
            'requirePayment', [], ['table' => true, 'recordKey' => (string) $subscription->id],
        ])->assertOk();
        $this->updateSnapshot($modal->json('components.0.snapshot'), [], 'callMountedAction')->assertOk();
        $this->assertDatabaseHas('subscriptions', [
            'id' => $subscription->id, 'payment_due_on' => '2026-12-16', 'payment_required_by' => $this->master->id,
        ]);
        $this->assertSame('2026-12-16', app(RequireSubscriptionPayment::class)->handle($subscription)->payment_due_on->toDateString());
        $this->get('/admin/assinaturas')->assertOk()->assertSee('Aguardando pagamento');

        $this->paid($subscription, live: true);
        $this->get('/admin/assinaturas')->assertOk()->assertSee('Quitada');
    }

    public function test_trial_is_honored_but_ended_controlled_term_requires_renewal(): void
    {
        config(['stripe.payment_grace_days' => 0]);
        $this->tenant->update(['trial_ends_at' => now()->addDay()]);
        $subscription = $this->subscribe($this->tenant);
        $owner = User::factory()->forTenant($this->tenant)->create()->assignRole(Role::Owner->value);
        $this->actingAs($owner);
        $this->get($this->customersUrl())->assertOk();

        $this->travel(1)->day();
        $this->get($this->customersUrl())->assertForbidden();
        $this->paid($subscription, live: true);
        $this->get($this->customersUrl())->assertOk();

        $this->travelTo(CarbonImmutable::parse('2027-01-06 04:00:00 UTC'));
        $this->assertSame(SubscriptionBillingStatus::NoCurrentTerm, app(SubscriptionBilling::class)->effectiveStatus($this->tenant));
        $this->get($this->customersUrl())->assertForbidden();
    }

    public function test_plan_change_inherits_control_and_creates_a_separate_deadline(): void
    {
        $subscription = $this->subscribe($this->tenant);
        $this->paid($subscription, live: true);
        $plan = Plan::query()->create([
            'code' => 'anual', 'name' => 'Anual', 'billing_interval' => 'annual', 'price' => '500.00',
        ]);
        $change = app(ChangeSubscriptionPlan::class)->handle($subscription, [
            'plan_id' => $plan->id, 'timing' => 'at_end', 'reason' => 'Solicitação',
        ], (string) Str::uuid());

        $replacement = app(TenantContext::class)->run($this->tenant, fn () => $change->replacement()->sole());
        $this->assertSame('2027-01-09', $replacement->payment_due_on->toDateString());
        $this->assertSame(SubscriptionBillingStatus::Paid, app(SubscriptionBilling::class)->effectiveStatus($this->tenant));
        $this->travelTo(CarbonImmutable::parse('2027-01-09 04:00:00 UTC'));
        $this->assertSame(SubscriptionBillingStatus::Overdue, app(SubscriptionBilling::class)->effectiveStatus($this->tenant));
    }

    private function customersUrl(): string
    {
        return '/painel/'.$this->tenant->slug.'/clientes';
    }

    private function subscribe(Tenant $tenant, bool $requirePayment = true): Subscription
    {
        return app(CreateSubscription::class)->handle([
            'tenant_id' => $tenant->id, 'plan_id' => $this->plan->id, 'require_payment' => $requirePayment,
        ], (string) Str::uuid());
    }

    private function paid(Subscription $subscription, bool $live): void
    {
        app(TenantContext::class)->run($subscription->tenant, function () use ($subscription, $live): void {
            $checkout = $subscription->checkouts()->make([
                'created_by' => $this->master->id, 'reference' => (string) Str::uuid(),
                'amount_minor' => 5000, 'currency' => 'BRL', 'live_mode' => $live,
                'status' => SubscriptionCheckoutStatus::Paid,
            ]);
            $checkout->forceFill([
                'gateway_session_id' => 'cs_'.($live ? 'live' : 'test').'_'.Str::random(20),
                'expires_at' => now()->addDay(), 'confirmed_at' => now(),
            ])->saveOrFail();
        });
    }
}
