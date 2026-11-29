<?php

namespace Tests\Feature\Filament;

use App\Actions\Commissions\ConfigureCommissionRate;
use App\Actions\FinancialEntries\RecordFinancialEntry;
use App\Enums\AppointmentStatus;
use App\Enums\Permission;
use App\Enums\Role;
use App\Filament\Company\Resources\Commissions\Pages\ListCommissions;
use App\Models\Appointment;
use App\Models\Branch;
use App\Models\Commission;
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
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Tests\TestCase;

class CommissionPanelTest extends TestCase
{
    use RefreshDatabase;
    use UpdatesLivewirePage;

    private Tenant $tenant;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolePermissionSeeder::class);
        $this->tenant = Tenant::factory()->create(['currency' => 'BRL', 'timezone' => 'America/Manaus']);
        $this->travelTo(CarbonImmutable::parse('2026-12-07 14:00:00 UTC'));
    }

    public function test_manager_configures_rate_from_the_panel_and_changes_are_audited(): void
    {
        $actor = $this->signIn($this->tenant);
        $professional = $this->professional($this->tenant, 'Marina');
        $page = $this->get($this->url())->assertOk()->assertSee('Configurar percentual');
        $modal = $this->updatePage($page, ListCommissions::class, [], 'mountAction', ['configureRate'])->assertOk();

        $this->updateSnapshot($modal->json('components.0.snapshot'), [
            'mountedActions.0.data.professional_id' => $professional->id,
            'mountedActions.0.data.rate' => '27,50',
        ], 'callMountedAction')->assertOk();

        $this->assertDatabaseHas('professionals', ['id' => $professional->id, 'commission_rate' => '27.50']);
        $this->assertDatabaseHas('commission_rate_changes', [
            'tenant_id' => $this->tenant->id,
            'professional_id' => $professional->id,
            'actor_id' => $actor->id,
            'previous_rate' => '0.00',
            'new_rate' => '27.50',
        ]);
    }

    public function test_commission_is_rounded_and_keeps_the_percentage_used_at_receipt(): void
    {
        $this->signIn($this->tenant);
        $professional = $this->professional($this->tenant, 'Marina');
        $this->runFor($this->tenant, function () use ($professional): void {
            $configure = app(ConfigureCommissionRate::class);
            $record = app(RecordFinancialEntry::class);
            $configure->handle(['professional_id' => $professional->id, 'rate' => '50']);
            $first = $this->appointment($professional, '11:00:00');
            $second = $this->appointment($professional, '12:00:00');
            $data = $this->payment();
            $firstPayment = $record->forAppointment($first, $data);
            $configure->handle(['professional_id' => $professional->id, 'rate' => '25']);
            $secondPayment = $record->forAppointment($second, $data);

            $this->assertDatabaseHas('commissions', [
                'financial_entry_id' => $firstPayment->id, 'professional_id' => $professional->id,
                'amount' => '5.01', 'rate' => '50.00', 'base_amount' => '10.01', 'currency' => 'BRL',
            ]);
            $this->assertDatabaseHas('commissions', ['financial_entry_id' => $secondPayment->id, 'amount' => '2.50', 'rate' => '25.00']);

            $this->assertInvalid(fn () => $record->forAppointment($first, $data), 'data.payment_method_id');
            $this->assertDatabaseCount('commissions', 2);
        });
        $this->get($this->url())->assertOk()->assertSee('Marina')->assertSee('5,01');
    }

    public function test_zero_rate_creates_no_commission_and_failed_generation_rolls_back_payment(): void
    {
        $this->signIn($this->tenant);
        $professional = $this->professional($this->tenant, 'Marina');
        $this->runFor($this->tenant, function () use ($professional): void {
            $record = app(RecordFinancialEntry::class);
            $data = $this->payment();
            $record->forAppointment($this->appointment($professional, '11:00:00'), $data);
            $this->assertDatabaseEmpty('commissions');

            app(ConfigureCommissionRate::class)->handle(['professional_id' => $professional->id, 'rate' => '20']);
            $next = $this->appointment($professional, '12:00:00');
            Commission::creating(static fn () => false);
            try {
                $record->forAppointment($next, $data);
                self::fail('O pagamento deveria ser revertido.');
            } catch (RuntimeException $exception) {
                $this->assertSame('The commission could not be saved.', $exception->getMessage());
            } finally {
                Commission::flushEventListeners();
            }

            $this->assertDatabaseMissing('financial_entries', ['appointment_id' => $next->id]);
            $this->assertDatabaseCount('financial_entries', 1);
        });
    }

    public function test_protects_other_tenants_and_limits_access_to_the_company_commission_report(): void
    {
        $other = Tenant::factory()->create();
        $foreign = $this->professional($other, 'Profissional externo');
        $this->signIn($other);
        $this->runFor($other, function () use ($foreign): void {
            app(ConfigureCommissionRate::class)->handle(['professional_id' => $foreign->id, 'rate' => '20']);
            app(RecordFinancialEntry::class)->forAppointment($this->appointment($foreign, '11:00:00'), $this->payment());
        });

        $this->signIn($this->tenant);
        $local = $this->professional($this->tenant, 'Marina');
        $this->get($this->url())->assertOk()->assertDontSee('Profissional externo');
        $this->runFor($this->tenant, function () use ($foreign, $local): void {
            $configure = app(ConfigureCommissionRate::class);
            $this->assertInvalid(fn () => $configure->handle(['professional_id' => $foreign->id, 'rate' => '25']), 'data.professional_id');
            $this->assertInvalid(fn () => $configure->handle(['professional_id' => $local->id, 'rate' => '100,01']), 'data.rate');
            $this->assertInvalid(fn () => $configure->handle(['professional_id' => $local->id, 'rate' => '12,345']), 'data.rate');
        });

        $this->signIn($this->tenant, Role::Barber);
        $this->get($this->url())->assertForbidden();
    }

    public function test_professional_management_does_not_serialize_the_commission_rate(): void
    {
        $this->signIn($this->tenant);
        $professional = $this->professional($this->tenant, 'Marina');
        $this->runFor($this->tenant, fn () => app(ConfigureCommissionRate::class)
            ->handle(['professional_id' => $professional->id, 'rate' => '27,50']));

        $editor = User::factory()->forTenant($this->tenant)->create();
        $editor->givePermissionTo(Permission::ProfessionalsView->value, Permission::ProfessionalsManage->value);
        $this->actingAs($editor);
        $this->get('/painel/'.$this->tenant->slug.'/profissionais/'.$professional->id.'/editar')
            ->assertOk()->assertDontSee('commission_rate');
    }

    private function appointment(Professional $professional, string $time): Appointment
    {
        $tenant = app(TenantContext::class)->get();
        $branch = Branch::factory()->for($tenant)->create(['is_active' => true]);
        $customer = Customer::query()->create(['name' => 'Cliente']);
        $category = ServiceCategory::query()->firstOrCreate(['name' => 'Serviços']);
        $service = Service::query()->firstOrCreate(['name' => 'Corte'], [
            'service_category_id' => $category->id, 'price' => '20.00', 'duration_minutes' => 30,
        ]);
        $start = CarbonImmutable::parse('2026-12-07 '.$time.' UTC');

        return Appointment::query()->create([
            'branch_id' => $branch->id,
            'customer_id' => $customer->id,
            'professional_id' => $professional->id,
            'service_id' => $service->id,
            'starts_at' => $start,
            'ends_at' => $start->addMinutes(30),
            'status' => AppointmentStatus::Completed,
            'price' => '10.01',
            'currency' => $tenant->currency,
        ]);
    }

    private function payment(): array
    {
        return [
            'financial_category_id' => FinancialCategory::query()->create(['name' => 'Serviços', 'type' => 'income'])->id,
            'payment_method_id' => PaymentMethod::query()->create(['name' => 'Pix', 'type' => 'pix'])->id,
        ];
    }

    private function professional(Tenant $tenant, string $name): Professional
    {
        return $this->runFor($tenant, fn () => Professional::query()->create(['name' => $name]));
    }

    private function assertInvalid(\Closure $action, string $field): void
    {
        try {
            $action();
            self::fail("A operação deveria rejeitar {$field}.");
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey($field, $exception->errors());
        }
    }

    private function runFor(Tenant $tenant, \Closure $callback): mixed
    {
        return app(TenantContext::class)->run($tenant, $callback);
    }

    private function signIn(Tenant $tenant, Role $role = Role::Manager): User
    {
        $user = User::factory()->forTenant($tenant)->create()->assignRole($role->value);
        $this->actingAs($user);

        return $user;
    }

    private function url(): string
    {
        return '/painel/'.$this->tenant->slug.'/comissoes';
    }
}
