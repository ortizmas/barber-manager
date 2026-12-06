<?php

namespace Tests\Feature\Filament;

use App\Actions\Subscriptions\CancelSubscription;
use App\Actions\Subscriptions\CreateSubscription as RegisterSubscription;
use App\Actions\Subscriptions\ReactivateSubscription;
use App\Enums\Permission;
use App\Enums\Role;
use App\Enums\SubscriptionStatus;
use App\Enums\TenantStatus;
use App\Filament\Resources\Subscriptions\Pages\CreateSubscription;
use App\Filament\Resources\Subscriptions\Pages\ListSubscriptions;
use App\Models\Plan;
use App\Models\Subscription;
use App\Models\Tenant;
use App\Models\User;
use App\Support\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class SubscriptionPanelTest extends TestCase
{
    use RefreshDatabase;
    use UpdatesLivewirePage;

    private Tenant $tenant;

    private User $master;

    private Plan $plan;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolePermissionSeeder::class);
        $this->master = User::factory()->create(['tenant_id' => null])->assignRole(Role::Master->value);
        $this->actingAs($this->master);
        $this->tenant = Tenant::factory()->create(['timezone' => 'America/Manaus', 'status' => TenantStatus::Active]);
        $this->plan = Plan::query()->create([
            'name' => 'Essencial', 'code' => 'essencial', 'billing_interval' => 'monthly', 'price' => '99.90',
        ]);
        $this->travelTo(CarbonImmutable::parse('2028-02-01 02:00:00 UTC'));
    }

    public function test_creates_and_cancels_in_the_master_panel_with_historical_terms(): void
    {
        $page = $this->get('/admin/assinaturas/create')->assertOk();
        $this->updatePage($page, CreateSubscription::class, [
            'data.tenant_id' => $this->tenant->id, 'data.plan_id' => $this->plan->id, 'data.price' => '1.00',
        ], 'create')->assertOk()->assertJsonStructure(['components' => [['effects' => ['redirect']]]]);

        $subscription = $this->inTenant(fn () => Subscription::query()->sole());
        $this->assertSame('2028-01-31', $subscription->starts_on->toDateString());
        $this->assertSame('2028-02-29', $subscription->ends_on->toDateString());
        $this->assertSame('99.90', $subscription->price);
        $this->assertSame($this->master->id, $subscription->created_by);
        $this->plan->update(['name' => 'Plano novo', 'price' => '123.00', 'billing_interval' => 'annual']);

        $list = $this->get('/admin/assinaturas')->assertOk()->assertSee('Essencial')->assertSee('99,90')->assertSee('Vigente');
        $modal = $this->updatePage($list, ListSubscriptions::class, [], 'mountAction', [
            'cancel', [], ['table' => true, 'recordKey' => (string) $subscription->id],
        ])->assertOk();
        $this->updateSnapshot($modal->json('components.0.snapshot'), ['mountedActions.0.data.reason' => 'Solicitação da empresa'], 'callMountedAction')
            ->assertOk();
        $this->assertDatabaseHas('subscriptions', [
            'id' => $subscription->id, 'canceled_by' => $this->master->id, 'canceled_on' => '2028-01-31',
            'canceled_at' => '2028-02-01 02:00:00', 'cancel_reason' => 'Solicitação da empresa',
        ]);
        $this->get('/admin/assinaturas')->assertOk()->assertSee('Cancelada');
        $replacement = app(RegisterSubscription::class)->handle($this->data(), (string) Str::uuid());
        $this->assertSame('2028-01-31', $replacement->starts_on->toDateString());
        $this->assertSame('Plano novo', $replacement->plan_name);
    }

    public function test_master_reactivates_a_canceled_subscription_and_adjusts_trial_from_the_list(): void
    {
        $subscription = app(RegisterSubscription::class)->handle($this->data(), Str::uuid()->toString());
        app(CancelSubscription::class)->handle($subscription, 'Cancelada por engano');

        $list = $this->get('/admin/assinaturas')->assertOk()->assertSee('Reativar')->assertSee('Ajustar período de teste');
        $modal = $this->updatePage($list, ListSubscriptions::class, [], 'mountAction', [
            'reactivate', [], ['table' => true, 'recordKey' => (string) $subscription->id],
        ])->assertOk();
        $this->updateSnapshot($modal->json('components.0.snapshot'), ['mountedActions.0.data.reason' => 'Corrigir cancelamento'], 'callMountedAction')->assertOk();
        $this->assertDatabaseHas('subscriptions', ['id' => $subscription->id, 'canceled_at' => null]);
        $this->assertDatabaseHas('subscription_reactivations', [
            'subscription_id' => $subscription->id, 'reactivated_by' => $this->master->id,
            'previous_canceled_by' => $this->master->id, 'previous_cancel_reason' => 'Cancelada por engano',
            'reason' => 'Corrigir cancelamento',
        ]);

        $list = $this->get('/admin/assinaturas')->assertOk()->assertSee('Vigente');
        $modal = $this->updatePage($list, ListSubscriptions::class, [], 'mountAction', [
            'adjustTrial', [], ['table' => true, 'recordKey' => (string) $subscription->id],
        ])->assertOk();
        $this->updateSnapshot($modal->json('components.0.snapshot'), ['mountedActions.0.data.trial_ends_at' => '2028-02-10 10:30:00'], 'callMountedAction')->assertOk();
        $this->assertSame('2028-02-10 14:30:00', $this->tenant->refresh()->trial_ends_at->toDateTimeString());
        $this->assertDatabaseHas('tenant_trial_changes', ['tenant_id' => $this->tenant->id, 'created_by' => $this->master->id]);
    }

    public function test_reactivation_preserves_cancellation_when_another_contract_overlaps(): void
    {
        $subscription = app(RegisterSubscription::class)->handle($this->data(), Str::uuid()->toString());
        $canceled = app(CancelSubscription::class)->handle($subscription, 'Cancelada por engano');
        app(RegisterSubscription::class)->handle($this->data(), Str::uuid()->toString());

        $this->assertInvalid(fn () => app(ReactivateSubscription::class)->handle($canceled, 'Corrigir'), 'reason');
        $this->assertDatabaseHas('subscriptions', ['id' => $canceled->id, 'cancel_reason' => 'Cancelada por engano']);
        $this->assertDatabaseEmpty('subscription_reactivations');

        $this->actingAs(User::factory()->forTenant($this->tenant)->create()->assignRole(Role::Owner->value));
        $this->expectException(AuthorizationException::class);
        app(ReactivateSubscription::class)->handle($canceled, 'Corrigir');
    }

    public function test_prevents_overlapping_periods_and_preserves_request_replays(): void
    {
        $action = app(RegisterSubscription::class);
        $request = (string) Str::uuid();
        $first = $action->handle($this->data(), $request);
        $next = $action->handle(['starts_on' => '2028-02-29'] + $this->data(), (string) Str::uuid());
        $this->assertSame(SubscriptionStatus::Scheduled, $next->status());
        $this->assertSame($first->id, $action->handle($this->data(), strtoupper($request))->id);
        $this->assertInvalid(fn () => $action->handle(['starts_on' => '2028-02-15'] + $this->data(), (string) Str::uuid()), 'data.starts_on');
        $this->assertInvalid(fn () => $action->handle(['starts_on' => '2028-01-30'] + $this->data(), (string) Str::uuid()), 'data.starts_on');
        $this->assertInvalid(fn () => $action->handle(['starts_on' => '2028-02-01'] + $this->data(), $request), 'data.tenant_id');

        try {
            DB::transaction(fn () => DB::table('subscriptions')->where('id', $next->id)->update(['starts_on' => '2028-02-28']));
            self::fail('O PostgreSQL aceitou períodos sobrepostos.');
        } catch (QueryException $exception) {
            $this->assertSame('23P01', $exception->getCode());
        }

        app(CancelSubscription::class)->handle($next, 'Alteração de data');
        $rescheduled = $action->handle(['starts_on' => '2028-02-29'] + $this->data(), (string) Str::uuid());
        $this->assertNotSame($next->id, $rescheduled->id);
        $this->travelTo(CarbonImmutable::parse('2028-02-29 04:00:00 UTC'));
        $this->assertSame(SubscriptionStatus::Expired, $first->status());
        $this->assertSame(SubscriptionStatus::Active, $rescheduled->status());
        $this->assertInvalid(fn () => app(CancelSubscription::class)->handle($first, 'Fora da vigência'), 'reason');
    }

    public function test_rejects_inactive_selectors_and_computes_annual_terms(): void
    {
        $action = app(RegisterSubscription::class);
        $this->tenant->update(['status' => TenantStatus::Suspended]);
        $this->assertInvalid(fn () => $action->handle($this->data(), (string) Str::uuid()), 'data.tenant_id');
        $this->tenant->update(['status' => TenantStatus::Active]);
        $this->plan->update(['is_active' => false]);
        $this->assertInvalid(fn () => $action->handle($this->data(), (string) Str::uuid()), 'data.plan_id');

        $this->plan->update(['is_active' => true, 'billing_interval' => 'annual']);
        $year = $action->handle(['starts_on' => '2028-02-29'] + $this->data(), (string) Str::uuid());
        $this->assertSame('2029-02-28', $year->ends_on->toDateString());
    }

    public function test_scopes_model_reads_and_only_allows_master_administration(): void
    {
        $other = Tenant::factory()->create(['status' => TenantStatus::Active]);
        $action = app(RegisterSubscription::class);
        $first = $action->handle($this->data(), (string) Str::uuid());
        $second = $action->handle(['tenant_id' => $other->id] + $this->data(), (string) Str::uuid());
        $this->assertSame(0, Subscription::query()->count());
        $this->assertSame($first->id, $this->inTenant(fn () => Subscription::query()->sole()->id));
        $this->assertSame($second->id, app(TenantContext::class)->run($other, fn () => Subscription::query()->sole()->id));

        $page = $this->get('/admin/assinaturas')->assertOk()->assertSee($this->tenant->name)->assertSee($other->name);
        $this->master->syncRoles([]);
        $this->updatePage($page, ListSubscriptions::class, ['tableSearch' => 'Essencial'])->assertForbidden();
        $this->get('/admin/assinaturas/create')->assertForbidden();

        foreach ([$this->tenant, $other] as $tenant) {
            $user = User::factory()->forTenant($tenant)->create()->assignRole(Role::Owner->value);
            $user->givePermissionTo(Permission::SubscriptionsManage->value);
            $this->actingAs($user);
            $this->get('/admin/assinaturas')->assertForbidden();
            $this->get('/painel/'.$tenant->slug.'/assinaturas')->assertNotFound();
            try {
                app(TenantContext::class)->run($tenant, fn () => $action->handle($this->data(), (string) Str::uuid()));
                self::fail('O usuário da empresa não deveria administrar assinaturas.');
            } catch (AuthorizationException $exception) {
                $this->assertDatabaseCount('subscriptions', 2);
            }
        }
    }

    private function assertInvalid(\Closure $call, string $field): void
    {
        try {
            $call();
            self::fail('A operação deveria ser rejeitada.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey($field, $exception->errors());
        }
    }

    private function data(): array
    {
        return ['tenant_id' => $this->tenant->id, 'plan_id' => $this->plan->id];
    }

    private function inTenant(\Closure $callback): mixed
    {
        return app(TenantContext::class)->run($this->tenant, $callback);
    }
}
