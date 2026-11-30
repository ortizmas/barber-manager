<?php

namespace Tests\Feature\Filament;

use App\Actions\FinancialEntries\RecordFinancialEntry;
use App\Actions\InventoryOrders\RecordInventoryOrder;
use App\Actions\Loyalty\CreditLoyaltyPoints;
use App\Actions\Loyalty\RedeemLoyaltyReward;
use App\Actions\Loyalty\SaveLoyaltyProgram;
use App\Enums\AppointmentStatus;
use App\Enums\Role;
use App\Filament\Company\Pages\LoyaltyLedger;
use App\Filament\Company\Pages\LoyaltySettings;
use App\Models\Appointment;
use App\Models\Branch;
use App\Models\Customer;
use App\Models\FinancialCategory;
use App\Models\LoyaltyMovement;
use App\Models\PaymentMethod;
use App\Models\Product;
use App\Models\Professional;
use App\Models\Service;
use App\Models\ServiceCategory;
use App\Models\Supplier;
use App\Models\Tenant;
use App\Models\User;
use App\Support\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class LoyaltyProgramPanelTest extends TestCase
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
        $this->travelTo(CarbonImmutable::parse('2026-12-07 14:00:00 UTC'));
    }

    public function test_configures_earns_redeems_and_displays_the_ledger_through_the_panel(): void
    {
        $fixture = $this->fixture();
        $other = Tenant::factory()->create();
        $page = $this->get($this->url())->assertOk()->assertSee('Programa de fidelidade');
        $settings = collect($this->program())->mapWithKeys(fn ($value, $key) => ['data.'.$key => $value])->all();
        $this->updatePage($page, LoyaltySettings::class, $settings + ['data.tenant_id' => $other->id], 'save')->assertOk();
        $this->assertDatabaseHas('loyalty_programs', ['tenant_id' => $this->tenant->id, 'is_enabled' => true, 'reward_points' => 4]);

        $cashier = $this->signIn($this->tenant, Role::Receptionist);
        $entry = $this->inTenant(fn () => app(RecordFinancialEntry::class)->forAppointment($fixture['appointment'], $fixture['payment']));
        $this->actingAs($this->manager);
        $this->assertDatabaseHas('loyalty_movements', [
            'customer_id' => $fixture['customer_id'], 'financial_entry_id' => $entry->id,
            'points' => 5, 'created_by' => $cashier->id,
        ]);

        $page = $this->get($this->url())->assertOk()->assertSee('Cliente Local')->assertSee('Resgatar');
        $modal = $this->updatePage($page, LoyaltySettings::class, [], 'mountAction', [
            'redeem', [], ['table' => true, 'recordKey' => (string) $fixture['customer_id']],
        ])->assertOk()->assertSee('Confirmar resgate')->assertSee('Toalha personalizada');
        $this->updateSnapshot($modal->json('components.0.snapshot'), [], 'callMountedAction')->assertOk();
        $this->assertDatabaseHas('loyalty_movements', [
            'tenant_id' => $this->tenant->id, 'customer_id' => $fixture['customer_id'], 'financial_entry_id' => null,
            'points' => -4, 'reward_name' => 'Toalha personalizada', 'created_by' => $this->manager->id,
        ]);

        $this->get($this->url())->assertOk()->assertDontSee('Resgatar');
        $this->get($this->url('extrato-de-pontos'))->assertOk()->assertSee('Toalha personalizada')
            ->assertSee('Atendimento #'.$fixture['appointment']->id);
        $this->assertDatabaseCount('financial_entries', 1);
    }

    public function test_credits_only_identified_sales_and_does_not_duplicate_a_credit(): void
    {
        $fixture = $this->fixture();

        $this->inTenant(function () use ($fixture): void {
            $orders = app(RecordInventoryOrder::class);
            $program = app(SaveLoyaltyProgram::class);
            $orders->handle($fixture['purchase'], (string) Str::uuid());
            $program->handle($this->program());
            $orders->handle(['customer_id' => null] + $fixture['sale'], (string) Str::uuid());
            $request = (string) Str::uuid();
            $sale = $orders->handle($fixture['sale'], $request);
            $this->assertSame($sale->id, $orders->handle($fixture['sale'], $request)->id);

            $program->handle(['points_per_transaction' => 8] + $this->program());
            app(CreditLoyaltyPoints::class)->handle($sale->financialEntry()->sole());
            $movement = LoyaltyMovement::query()->sole();
            $this->assertSame(5, $movement->points);
            $this->assertSame($sale->financial_entry_id, $movement->financial_entry_id);

            $program->handle(['is_enabled' => false] + $this->program());
            $orders->handle($fixture['sale'], (string) Str::uuid());
        });

        $this->assertDatabaseCount('inventory_orders', 4);
        $this->assertDatabaseCount('loyalty_movements', 1);
    }

    public function test_disabling_preserves_points_and_redemptions_are_idempotent_and_check_the_reward(): void
    {
        $fixture = $this->fixture();

        $this->inTenant(function () use ($fixture): void {
            $settings = app(SaveLoyaltyProgram::class);
            $settings->handle($this->program());
            app(RecordFinancialEntry::class)->forAppointment($fixture['appointment'], $fixture['payment']);
            $redeem = app(RedeemLoyaltyReward::class);
            $details = $this->rewardDetails();
            $movement = $redeem->handle($fixture['customer_id'], $details);
            $this->assertInvalid(fn () => $redeem->handle($fixture['customer_id'], $this->rewardDetails()), 'data.reward_name');
            $this->assertInvalid(fn () => $redeem->handle($fixture['customer_id'], ['reward_points' => 1] + $this->rewardDetails()), 'data.reward_name');

            $settings->handle(['is_enabled' => false, 'reward_name' => 'Nova recompensa'] + $this->program());
            $this->assertSame($movement->id, $redeem->handle($fixture['customer_id'], $details)->id);
            $this->assertInvalid(fn () => $redeem->handle($fixture['customer_id'], $this->rewardDetails()), 'data.reward_name');
            $this->assertSame(1, (int) LoyaltyMovement::query()->sum('points'));
            $this->assertSame('Toalha personalizada', $movement->refresh()->reward_name);
        });
    }

    public function test_isolates_customers_movements_and_livewire_requests_between_companies(): void
    {
        $other = Tenant::factory()->create();
        $external = $this->fixture($other, 'Externo');
        $this->signIn($other);
        $this->inTenant(function () use ($external): void {
            app(SaveLoyaltyProgram::class)->handle($this->program());
            app(RecordFinancialEntry::class)->forAppointment($external['appointment'], $external['payment']);
        }, $other);

        $this->actingAs($this->manager);
        $page = $this->get($this->url())->assertOk()->assertDontSee('Cliente Externo');
        $ledger = $this->get($this->url('extrato-de-pontos'))->assertOk()->assertDontSee('Cliente Externo');
        $this->get('/painel/'.$other->slug.'/extrato-de-pontos')->assertNotFound();
        $this->inTenant(fn () => $this->assertInvalid(
            fn () => app(RedeemLoyaltyReward::class)->handle($external['customer_id'], $this->rewardDetails()), 'data.reward_name',
        ));

        $this->manager->syncRoles([Role::Receptionist->value]);
        $this->updatePage($page, LoyaltySettings::class, ['data.is_enabled' => true], 'save')->assertForbidden();
        $this->updatePage($ledger, LoyaltyLedger::class, ['tableSearch' => 'Cliente'])->assertForbidden();
        $this->assertDatabaseCount('loyalty_programs', 1);
        $this->assertDatabaseCount('loyalty_movements', 1);
    }

    private function program(): array
    {
        return [
            'is_enabled' => true, 'points_per_transaction' => 5,
            'reward_points' => 4, 'reward_name' => 'Toalha personalizada',
        ];
    }

    private function rewardDetails(): array
    {
        return ['request_id' => (string) Str::uuid()] + collect($this->program())->only(['reward_name', 'reward_points'])->all();
    }

    private function fixture(?Tenant $tenant = null, string $suffix = 'Local'): array
    {
        $tenant ??= $this->tenant;

        return $this->inTenant(function () use ($tenant, $suffix): array {
            $branch = Branch::factory()->for($tenant)->create(['is_active' => true]);
            $customer = Customer::query()->create(['name' => 'Cliente '.$suffix]);
            $professional = Professional::query()->create(['name' => 'Profissional']);
            $serviceCategory = ServiceCategory::query()->create(['name' => 'Serviços']);
            $service = Service::query()->create([
                'name' => 'Corte', 'service_category_id' => $serviceCategory->id,
                'price' => '80.00', 'duration_minutes' => 30,
            ]);
            $appointment = Appointment::query()->create([
                'branch_id' => $branch->id, 'customer_id' => $customer->id, 'professional_id' => $professional->id,
                'service_id' => $service->id, 'starts_at' => '2026-12-07 13:00:00', 'ends_at' => '2026-12-07 13:30:00',
                'status' => AppointmentStatus::Completed, 'price' => '80.00', 'currency' => $tenant->currency,
            ]);
            $income = FinancialCategory::query()->create(['name' => 'Receita', 'type' => 'income']);
            $expense = FinancialCategory::query()->create(['name' => 'Despesa', 'type' => 'expense']);
            $pix = PaymentMethod::query()->create(['name' => 'Pix', 'type' => 'pix']);
            $supplier = Supplier::query()->create(['name' => 'Distribuidora']);
            $product = Product::query()->create(['name' => 'Pomada', 'sku' => 'PM', 'price' => '20.00']);
            $payment = ['payment_method_id' => $pix->id, 'financial_category_id' => $income->id];

            return [
                'customer_id' => $customer->id,
                'appointment' => $appointment,
                'payment' => $payment,
                'purchase' => [
                    'type' => 'purchase', 'branch_id' => $branch->id, 'supplier_id' => $supplier->id,
                    'financial_category_id' => $expense->id, 'payment_method_id' => $pix->id,
                    'items' => [['product_id' => $product->id, 'quantity' => 5, 'unit_price' => '6.00']],
                ],
                'sale' => [
                    'type' => 'sale', 'branch_id' => $branch->id, 'customer_id' => $customer->id,
                    'items' => [['product_id' => $product->id, 'quantity' => 1]],
                ] + $payment,
            ];
        }, $tenant);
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

    private function url(string $slug = 'programa-de-fidelidade'): string
    {
        return '/painel/'.$this->tenant->slug.'/'.$slug;
    }
}
