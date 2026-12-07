<?php

namespace Tests\Feature\Filament;

use App\Actions\Subscriptions\CancelSubscription;
use App\Actions\Subscriptions\ChangeSubscriptionPlan;
use App\Actions\Subscriptions\CreateSubscription;
use App\Enums\Permission;
use App\Enums\PlanFeature;
use App\Enums\Role;
use App\Enums\SubscriptionStatus;
use App\Filament\Resources\Subscriptions\Pages\ListSubscriptions;
use App\Models\Plan;
use App\Models\Subscription;
use App\Models\SubscriptionPlanChange;
use App\Models\Tenant;
use App\Models\User;
use App\Services\Subscriptions\PlanAccess;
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

class SubscriptionPlanChangeTest extends TestCase
{
    use RefreshDatabase;
    use UpdatesLivewirePage;

    private Tenant $tenant;

    private User $master;

    private Plan $base;

    private Plan $target;

    private Subscription $source;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolePermissionSeeder::class);
        $this->master = User::factory()->create()->assignRole(Role::Master->value);
        $this->actingAs($this->master);
        $this->travelTo(CarbonImmutable::parse('2026-12-07 02:00:00 UTC'));
        $this->tenant = Tenant::factory()->create(['timezone' => 'America/Manaus']);
        $this->base = $this->plan('essencial', 'Essencial', '50.00');
        $this->target = $this->plan('pro', 'Profissional', '90.00');
        $this->source = app(CreateSubscription::class)->handle([
            'tenant_id' => $this->tenant->id, 'plan_id' => $this->base->id,
        ], (string) Str::uuid());
    }

    public function test_master_changes_plan_immediately_through_the_sidebar_panel(): void
    {
        $page = $this->get('/admin/assinaturas')->assertOk()->assertSee('Trocar plano');
        $modal = $this->updatePage($page, ListSubscriptions::class, [], 'mountAction', [
            'changePlan', [], ['table' => true, 'recordKey' => (string) $this->source->id],
        ])->assertOk();
        $this->updateSnapshot($modal->json('components.0.snapshot'), [], 'callSchemaComponentMethod', [
            'mountedActionSchema0.plan_id', 'getOptionsForJs',
        ])->assertOk()
            ->assertJsonCount(1, 'components.0.effects.returns.0')
            ->assertJsonPath('components.0.effects.returns.0.0.value', (string) $this->target->id);

        $result = $this->updateSnapshot($modal->json('components.0.snapshot'), [
            'mountedActions.0.data.plan_id' => (string) $this->target->id,
            'mountedActions.0.data.timing' => 'immediate',
            'mountedActions.0.data.reason' => 'Cliente solicitou upgrade',
        ], 'callMountedAction')->assertOk();
        $errors = json_decode($result->json('components.0.snapshot'), true, flags: JSON_THROW_ON_ERROR)['memo']['errors'];
        $this->assertEmpty($errors, json_encode($errors));

        $this->assertDatabaseHas('subscription_plan_changes', [
            'source_subscription_id' => $this->source->id,
            'created_by' => $this->master->id,
            'reason' => 'Cliente solicitou upgrade',
            'timing' => 'immediate',
        ]);
        $this->assertDatabaseHas('subscriptions', ['plan_id' => $this->target->id, 'starts_on' => '2026-12-06', 'price' => '90.00']);
        $this->assertSame(SubscriptionStatus::Replaced, $this->source->refresh()->status());
        $this->assertSame('50.00', $this->source->price);
        $this->assertSame('2027-01-06', $this->source->ends_on->toDateString());
        $this->get('/admin/assinaturas')->assertOk()->assertSee('Substituída')->assertSee('Profissional');
    }

    public function test_scheduled_change_switches_features_at_the_expiration_boundary(): void
    {
        $this->target->update(['disabled_features' => [PlanFeature::Inventory->value]]);
        $action = app(ChangeSubscriptionPlan::class);
        $requestId = (string) Str::uuid();
        $data = $this->data('at_end');
        $change = $action->handle($this->source, $data, $requestId);
        $replacement = $this->replacement($change);
        $this->assertNull($this->source->refresh()->canceled_at);
        $this->assertSame('2027-01-06', $replacement->starts_on->toDateString());
        $this->assertSame(SubscriptionStatus::Scheduled, $replacement->status());
        $this->assertTrue(app(PlanAccess::class)->allows(PlanFeature::Inventory, $this->tenant));

        $this->target->update(['price' => '105.00']);
        $this->assertSame($change->id, $action->handle($this->source, $data, strtoupper($requestId))->id);
        $this->assertSame('90.00', $replacement->refresh()->price);
        $this->assertInvalid(fn () => $action->handle($this->source, ['reason' => 'Diferente'] + $data, $requestId), 'data.plan_id');
        $this->assertInvalid(fn () => $action->handle($this->source, $data, (string) Str::uuid()), 'data.timing');

        $this->travelTo(CarbonImmutable::parse('2027-01-06 04:00:00 UTC'));
        $this->assertSame(SubscriptionStatus::Active, $replacement->status());
        $this->assertFalse(app(PlanAccess::class)->allows(PlanFeature::Inventory, $this->tenant));
        $this->assertDatabaseCount('subscription_plan_changes', 1);
    }

    public function test_canceled_schedule_can_be_replaced_and_failed_immediate_change_rolls_back(): void
    {
        $action = app(ChangeSubscriptionPlan::class);
        $old = $action->handle($this->source, $this->data('at_end'), (string) Str::uuid());
        app(CancelSubscription::class)->handle($this->replacement($old), 'Desistência');
        $new = $action->handle($this->source, $this->data('at_end'), (string) Str::uuid());
        $this->assertNotSame($old->id, $new->id);
        app(CancelSubscription::class)->handle($this->replacement($new), 'Nova desistência');

        app(CreateSubscription::class)->handle([
            'tenant_id' => $this->tenant->id, 'plan_id' => $this->base->id, 'starts_on' => '2027-01-06',
        ], (string) Str::uuid());
        $this->target->update(['billing_interval' => 'annual']);
        $this->assertInvalid(fn () => $action->handle($this->source, $this->data('immediate'), (string) Str::uuid()), 'data.timing');
        $this->assertNull($this->source->refresh()->canceled_at);
        $this->assertSame(SubscriptionStatus::Active, $this->source->status());
        $this->assertDatabaseCount('subscription_plan_changes', 2);
    }

    public function test_restricts_changes_and_the_database_rejects_cross_tenant_history(): void
    {
        $other = Tenant::factory()->create();
        $foreign = app(CreateSubscription::class)->handle([
            'tenant_id' => $other->id, 'plan_id' => $this->base->id,
        ], (string) Str::uuid());

        try {
            DB::transaction(fn () => DB::table('subscription_plan_changes')->insert([
                'tenant_id' => $this->tenant->id, 'source_subscription_id' => $this->source->id,
                'replacement_subscription_id' => $foreign->id, 'created_by' => $this->master->id,
                'request_id' => (string) Str::uuid(), 'timing' => 'immediate', 'reason' => 'Inválido',
            ]));
            self::fail('O PostgreSQL aceitou uma referência de outra empresa.');
        } catch (QueryException $exception) {
            $this->assertSame('23503', $exception->getCode());
        }

        $this->target->update(['is_active' => false]);
        $action = app(ChangeSubscriptionPlan::class);
        $this->assertInvalid(fn () => $action->handle($this->source, $this->data('immediate'), (string) Str::uuid()), 'data.plan_id');
        $this->assertNull($this->source->refresh()->canceled_at);
        $this->assertDatabaseEmpty('subscription_plan_changes');

        $owner = User::factory()->forTenant($other)->create()->assignRole(Role::Owner->value);
        $owner->givePermissionTo(Permission::SubscriptionsManage->value);
        $this->actingAs($owner)->get('/admin/assinaturas')->assertForbidden();
        $this->expectException(AuthorizationException::class);
        $action->handle($this->source, $this->data('immediate'), (string) Str::uuid());
    }

    private function replacement(SubscriptionPlanChange $change): Subscription
    {
        return app(TenantContext::class)->run($this->tenant, fn () => $change->replacement()->sole());
    }

    private function plan(string $code, string $name, string $price): Plan
    {
        return Plan::query()->create(compact('code', 'name', 'price') + ['billing_interval' => 'monthly']);
    }

    private function data(string $timing): array
    {
        return ['plan_id' => $this->target->id, 'timing' => $timing, 'reason' => 'Solicitação da empresa'];
    }

    private function assertInvalid(\Closure $call, string $field): void
    {
        try {
            $call();
            self::fail('A troca deveria ser rejeitada.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey($field, $exception->errors());
        }
    }
}
