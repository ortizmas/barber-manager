<?php

namespace Tests\Feature\Filament;

use App\Actions\CashSessions\CloseCashSession;
use App\Actions\CashSessions\OpenCashSession;
use App\Actions\Club\SaveClubPlan;
use App\Actions\Club\StartClubCycle;
use App\Actions\Club\UseClubVisit;
use App\Actions\FinancialEntries\RecordFinancialEntry;
use App\Actions\FinancialEntries\VoidFinancialEntry;
use App\Enums\AppointmentStatus;
use App\Enums\Role;
use App\Filament\Company\Pages\AppointmentCalendar;
use App\Filament\Company\Resources\ClubCycles\Pages\CreateClubCycle;
use App\Filament\Company\Resources\ClubPlans\Pages\CreateClubPlan;
use App\Filament\Company\Resources\ClubPlans\Pages\ListClubPlans;
use App\Models\Appointment;
use App\Models\Branch;
use App\Models\ClubPlan;
use App\Models\Customer;
use App\Models\FinancialCategory;
use App\Models\PaymentMethod;
use App\Models\Professional;
use App\Models\Service;
use App\Models\ServiceCategory;
use App\Models\Tenant;
use App\Models\User;
use App\Support\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class ClubPanelTest extends TestCase
{
    use RefreshDatabase;
    use UpdatesLivewirePage;

    private Tenant $tenant;

    private User $manager;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolePermissionSeeder::class);
        $this->tenant = Tenant::factory()->create(['currency' => 'BRL', 'timezone' => 'America/Manaus']);
        $this->manager = $this->signIn($this->tenant);
        $this->travelTo(CarbonImmutable::parse('2027-01-31 17:00:00 UTC'));
    }

    public function test_creates_a_plan_activates_membership_and_uses_it_on_the_calendar(): void
    {
        $fixture = $this->fixture($this->tenant);
        $other = Tenant::factory()->create();
        $planPage = $this->get($this->url('planos-do-clube/criar'))->assertOk();
        $this->updatePage($planPage, CreateClubPlan::class, [
            'data.name' => 'Clube Essencial', 'data.price' => '80,50', 'data.service_id' => $fixture['service_id'],
            'data.visit_limit' => 1, 'data.tenant_id' => $other->id,
        ], 'create')->assertOk()->assertJsonStructure(['components' => [['effects' => ['redirect']]]]);
        $plan = $this->inTenant(fn () => ClubPlan::query()->sole());

        $page = $this->get($this->url('assinantes-do-clube/criar'))->assertOk();
        $updates = collect($fixture['payment'] + ['club_plan_id' => $plan->id])
            ->mapWithKeys(fn ($value, $name) => ['data.'.$name => $value])->all();
        $this->updatePage($page, CreateClubCycle::class, $updates, 'create')
            ->assertOk()->assertJsonStructure(['components' => [['effects' => ['redirect']]]]);

        $this->assertDatabaseHas('club_cycles', [
            'tenant_id' => $this->tenant->id, 'customer_id' => $fixture['customer_id'], 'starts_on' => '2027-01-31',
            'expires_on' => '2027-02-28', 'visit_limit' => 1, 'plan_name' => 'Clube Essencial',
        ]);
        $this->assertDatabaseHas('financial_entries', ['amount' => '80.50', 'type' => 'income', 'appointment_id' => null]);
        $this->get($this->url('assinantes-do-clube'))->assertOk()->assertSee('Clube Essencial')->assertSee('Vigente');

        $cashier = $this->signIn($this->tenant, Role::Receptionist);
        $appointment = $this->appointment($fixture, '2027-01-31 13:30:00');
        $calendar = $this->get($this->url('agenda'))->assertOk()->assertSee('Usar clube');
        $modal = $this->updatePage($calendar, AppointmentCalendar::class, [], 'mountAction', [
            'useClubVisit', ['appointment' => $appointment->id],
        ])->assertOk();
        $this->updateSnapshot($modal->json('components.0.snapshot'), [], 'callMountedAction')->assertOk()->assertSee('Coberto pelo clube');
        $this->assertDatabaseHas('club_visits', ['appointment_id' => $appointment->id, 'created_by' => $cashier->id]);
        $this->assertDatabaseCount('financial_entries', 1);
    }

    public function test_cycle_snapshots_plan_and_renews_only_after_expiration(): void
    {
        $fixture = $this->fixture($this->tenant);
        $this->inTenant(function () use ($fixture): void {
            $plan = $this->plan($fixture);
            $data = $fixture['payment'] + ['club_plan_id' => $plan->id];
            $action = app(StartClubCycle::class);
            $requestId = (string) Str::uuid();
            $cycle = $action->handle($data, $requestId);
            $this->assertInvalid(fn () => $action->handle($data, (string) Str::uuid()), 'data.customer_id');

            $plan->update(['name' => 'Clube Novo', 'price' => '100.00', 'visit_limit' => 3]);
            $this->assertSame($cycle->id, $action->handle($data, $requestId)->id);
            $this->assertSame('Clube Local', $cycle->refresh()->plan_name);
            $this->assertSame('80.50', $cycle->financialEntry()->sole()->amount);
            $this->assertSame(1, $cycle->visit_limit);
            $this->assertInvalid(fn () => app(VoidFinancialEntry::class)->handle($cycle->financialEntry()->sole(), 'Cancelamento'), 'reason');

            $this->travelTo(CarbonImmutable::parse('2027-02-28 04:00:00 UTC'));
            $next = $action->handle($data, (string) Str::uuid());
            $this->assertSame('2027-02-28', $next->starts_on->toDateString());
            $this->assertSame('2027-03-28', $next->expires_on->toDateString());
            $this->assertSame(3, $next->visit_limit);
        });

        $this->assertDatabaseCount('club_cycles', 2);
        $this->assertDatabaseCount('financial_entries', 2);
    }

    public function test_consumption_is_idempotent_and_rejects_excess_or_outside_coverage(): void
    {
        $fixture = $this->fixture($this->tenant);
        $first = $this->appointment($fixture, '2027-01-31 13:00:00');
        $second = $this->appointment($fixture, '2027-01-31 14:30:00');
        $expired = $this->appointment($fixture, '2027-02-28 13:00:00');
        $earlier = $this->appointment($fixture, '2027-01-30 13:00:00');

        $this->inTenant(function () use ($fixture, $first, $second, $expired, $earlier): void {
            $action = app(UseClubVisit::class);
            $this->assertInvalid(fn () => $action->handle($first), 'club');
            app(StartClubCycle::class)->handle($fixture['payment'] + ['club_plan_id' => $this->plan($fixture)->id], (string) Str::uuid());
            $this->assertInvalid(fn () => $action->handle($expired), 'club');
            $this->assertInvalid(fn () => $action->handle($earlier), 'club');
            $used = $action->handle($first);
            $this->assertSame($used->id, $action->handle($first)->id);
            $this->assertInvalid(fn () => $action->handle($second), 'club');
            $this->assertInvalid(fn () => app(RecordFinancialEntry::class)->forAppointment($first, $fixture['payment']), 'data.payment_method_id');
        });

        $this->assertDatabaseCount('club_visits', 1);
        $this->assertDatabaseCount('financial_entries', 1);
    }

    public function test_cash_and_cross_tenant_guards_are_enforced(): void
    {
        $fixture = $this->fixture($this->tenant);
        $foreign = Tenant::factory()->create();
        $this->signIn($foreign);
        $foreignData = $this->fixture($foreign);
        $foreignPlan = $this->inTenant(fn () => $this->plan($foreignData, 'Plano Externo'), $foreign);
        $this->actingAs($this->manager);

        $this->inTenant(function () use ($fixture, $foreignData, $foreignPlan): void {
            $plan = $this->plan($fixture);
            $action = app(StartClubCycle::class);
            $data = $fixture['payment'] + ['club_plan_id' => $plan->id];
            $this->assertInvalid(fn () => $action->handle(['club_plan_id' => $foreignPlan->id] + $data, (string) Str::uuid()), 'data.club_plan_id');
            $this->assertInvalid(fn () => $action->handle(['customer_id' => $foreignData['customer_id']] + $data, (string) Str::uuid()), 'data.customer_id');
            $cash = PaymentMethod::query()->create(['type' => 'cash', 'name' => 'Dinheiro']);
            $data['payment_method_id'] = $cash->id;
            $this->assertInvalid(fn () => $action->handle($data, (string) Str::uuid()), 'data.payment_method_id');
            $this->assertDatabaseEmpty('club_cycles');

            $session = app(OpenCashSession::class)->handle($data + ['opening_amount' => '10.00'], (string) Str::uuid());
            $cycle = $action->handle($data, (string) Str::uuid());
            $this->assertSame($session->id, $cycle->financialEntry()->sole()->cash_session_id);
            $this->assertSame('90.50', app(CloseCashSession::class)->handle($session, '90.50')->expected_amount);
        });

        $page = $this->get($this->url('planos-do-clube'))->assertOk()->assertDontSee('Plano Externo');
        $this->get($this->url('planos-do-clube/'.$foreignPlan->id.'/editar'))->assertNotFound();
        $this->manager->syncRoles([Role::Receptionist->value]);
        $this->updatePage($page, ListClubPlans::class, ['tableSearch' => 'Clube'])->assertForbidden();
        $this->get($this->url('assinantes-do-clube'))->assertForbidden();
        $this->assertDatabaseCount('club_cycles', 1);
    }

    private function fixture(Tenant $tenant): array
    {
        return $this->inTenant(function () use ($tenant): array {
            $branch = Branch::factory()->for($tenant)->create(['is_active' => true]);
            $customer = Customer::query()->create(['name' => 'Cliente do clube']);
            $professional = Professional::query()->create(['name' => 'Profissional']);
            $category = ServiceCategory::query()->create(['name' => 'Cortes']);
            $service = Service::query()->create([
                'service_category_id' => $category->id, 'name' => 'Corte do clube', 'duration_minutes' => 30, 'price' => '50.00',
            ]);

            return [
                'branch_id' => $branch->id, 'customer_id' => $customer->id, 'professional_id' => $professional->id,
                'service_id' => $service->id,
                'payment' => [
                    'branch_id' => $branch->id, 'customer_id' => $customer->id,
                    'financial_category_id' => FinancialCategory::query()->create(['name' => 'Clube', 'type' => 'income'])->id,
                    'payment_method_id' => PaymentMethod::query()->create(['name' => 'Pix', 'type' => 'pix'])->id,
                ],
            ];
        }, $tenant);
    }

    private function appointment(array $fixture, string $start): Appointment
    {
        return $this->inTenant(fn () => Appointment::query()->create(collect($fixture)->except('payment')->all() + [
            'starts_at' => $start, 'ends_at' => CarbonImmutable::parse($start, 'UTC')->addMinutes(30),
            'status' => AppointmentStatus::Completed, 'price' => '50.00', 'currency' => 'BRL',
        ]));
    }

    private function plan(array $fixture, string $name = 'Clube Local'): ClubPlan
    {
        return app(SaveClubPlan::class)->handle([
            'name' => $name, 'price' => '80.50', 'service_id' => $fixture['service_id'],
            'visit_limit' => 1, 'is_active' => true,
        ]);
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

    private function signIn(Tenant $tenant, Role $role = Role::Manager): User
    {
        $user = User::factory()->forTenant($tenant)->create()->assignRole($role->value);
        $this->actingAs($user);

        return $user;
    }

    private function inTenant(\Closure $callback, ?Tenant $tenant = null): mixed
    {
        return app(TenantContext::class)->run($tenant ?? $this->tenant, $callback);
    }

    private function url(string $path): string
    {
        return '/painel/'.$this->tenant->slug.'/'.$path;
    }
}
