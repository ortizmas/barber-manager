<?php

namespace Tests\Feature\Filament;

use App\Actions\CashSessions\CloseCashSession;
use App\Actions\CashSessions\OpenCashSession;
use App\Actions\Coupons\SaveCoupon;
use App\Actions\FinancialEntries\RecordFinancialEntry;
use App\Actions\FinancialEntries\VoidFinancialEntry;
use App\Enums\AppointmentStatus;
use App\Enums\Role;
use App\Filament\Company\Pages\AppointmentCalendar;
use App\Models\Appointment;
use App\Models\Branch;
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
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class AppointmentPaymentTest extends TestCase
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

    public function test_receptionist_can_record_payment_from_the_calendar_with_original_price_and_currency(): void
    {
        $actor = $this->signIn($this->tenant, Role::Receptionist);
        $appointment = $this->appointment($this->tenant);
        $data = $this->paymentData($this->tenant);
        $this->tenant->update(['currency' => 'USD']);
        $page = $this->get($this->url())->assertOk()->assertSee('Registrar pagamento');

        $modal = $this->updatePage($page, AppointmentCalendar::class, [], 'mountAction', [
            'recordPayment', ['appointment' => $appointment->id],
        ])->assertOk();
        $response = $this->updateSnapshot($modal->json('components.0.snapshot'), [
            'mountedActions.0.data.financial_category_id' => $data['financial_category_id'],
            'mountedActions.0.data.payment_method_id' => $data['payment_method_id'],
            'mountedActions.0.data.amount' => '1.00',
        ], 'callMountedAction')->assertOk();
        $response->assertSee('Pago');

        $this->assertDatabaseHas('financial_entries', $data + [
            'appointment_id' => $appointment->id,
            'tenant_id' => $this->tenant->id,
            'branch_id' => $appointment->branch_id,
            'amount' => '49.90',
            'currency' => 'BRL',
            'type' => 'income',
            'occurred_on' => '2026-12-07',
            'created_by' => $actor->id,
            'cash_session_id' => null,
        ]);
    }

    public function test_coupon_reduces_the_appointment_receipt_and_commission_base(): void
    {
        $this->signIn($this->tenant);
        $appointment = $this->appointment($this->tenant);
        $data = $this->paymentData($this->tenant);
        $this->runFor($this->tenant, function () use ($appointment): void {
            Professional::query()->findOrFail($appointment->professional_id)->forceFill(['commission_rate' => '10.00'])->saveOrFail();
            app(SaveCoupon::class)->handle([
                'code' => 'CORTE5', 'type' => 'fixed', 'discount_value' => '5.00', 'is_active' => true,
            ]);
        });
        $this->signIn($this->tenant, Role::Receptionist);

        $page = $this->get($this->url())->assertOk();
        $modal = $this->updatePage($page, AppointmentCalendar::class, [], 'mountAction', [
            'recordPayment', ['appointment' => $appointment->id],
        ])->assertOk();
        $this->updateSnapshot($modal->json('components.0.snapshot'), [
            'mountedActions.0.data.financial_category_id' => $data['financial_category_id'],
            'mountedActions.0.data.payment_method_id' => $data['payment_method_id'],
            'mountedActions.0.data.coupon_code' => 'corte5',
        ], 'callMountedAction')->assertOk()->assertSee('Pago');

        $this->assertDatabaseHas('appointments', ['id' => $appointment->id, 'price' => '49.90']);
        $this->assertDatabaseHas('financial_entries', ['appointment_id' => $appointment->id, 'amount' => '44.90']);
        $this->assertDatabaseHas('commissions', ['base_amount' => '44.90', 'amount' => '4.49']);
        $this->assertDatabaseHas('coupon_redemptions', [
            'code' => 'CORTE5', 'gross_amount' => '49.90', 'discount_amount' => '5.00', 'net_amount' => '44.90',
        ]);
    }

    public function test_cash_payment_requires_an_open_session_and_is_included_once_in_closing(): void
    {
        $this->signIn($this->tenant);
        $appointment = $this->appointment($this->tenant);
        $data = $this->paymentData($this->tenant, 'cash');

        $this->runFor($this->tenant, function () use ($appointment, $data): void {
            $record = app(RecordFinancialEntry::class);
            $this->assertInvalid(fn () => $record->forAppointment($appointment, $data), 'data.payment_method_id');
            $this->assertDatabaseEmpty('financial_entries');

            $session = app(OpenCashSession::class)->handle([
                'branch_id' => $appointment->branch_id, 'opening_amount' => '10',
            ], (string) Str::uuid());
            $entry = $record->forAppointment($appointment, $data);
            $this->assertSame($session->id, $entry->cash_session_id);
            $this->assertInvalid(fn () => $record->forAppointment($appointment, $data), 'data.payment_method_id');
            $this->assertInvalid(fn () => app(VoidFinancialEntry::class)->handle($entry, 'Tentativa'), 'reason');
            $closed = app(CloseCashSession::class)->handle($session, '59,90');

            $this->assertSame('59.90', $closed->expected_amount);
            $this->assertSame('0.00', $closed->difference_amount);
            $this->assertDatabaseCount('financial_entries', 1);
        });
    }

    public function test_invalid_states_wrong_type_and_foreign_selectors_do_not_create_revenue(): void
    {
        $this->signIn($this->tenant);
        $appointment = $this->appointment($this->tenant);
        $scheduled = $this->appointment($this->tenant, AppointmentStatus::Scheduled);
        $free = $this->appointment($this->tenant, price: '0.00');
        $data = $this->paymentData($this->tenant);
        $other = Tenant::factory()->create();
        $foreign = $this->paymentData($other);
        $expense = $this->runFor($this->tenant, fn () => FinancialCategory::query()->create(['name' => 'Compras', 'type' => 'expense']));

        $this->get($this->url())->assertOk()->assertSee('Sem cobrança');
        $this->runFor($this->tenant, function () use ($appointment, $scheduled, $free, $data, $foreign, $expense): void {
            $action = app(RecordFinancialEntry::class);

            foreach ([$scheduled, $free] as $unpayable) {
                $this->assertInvalid(fn () => $action->forAppointment($unpayable, $data), 'data.payment_method_id');
            }
            foreach (array_keys($foreign) as $field) {
                $this->assertInvalid(fn () => $action->forAppointment($appointment, [$field => $foreign[$field]] + $data), 'data.'.$field);
            }

            $this->assertInvalid(fn () => $action->forAppointment($appointment, ['financial_category_id' => $expense->id] + $data), 'data.financial_category_id');
        });

        $this->assertDatabaseEmpty('financial_entries');
    }

    public function test_foreign_appointments_and_view_only_users_cannot_register_payment(): void
    {
        $this->signIn($this->tenant);
        $foreign = $this->appointment(Tenant::factory()->create());
        $local = $this->appointment($this->tenant);
        $data = $this->paymentData($this->tenant);

        try {
            $this->runFor($this->tenant, fn () => app(RecordFinancialEntry::class)->forAppointment($foreign, $data));
            self::fail('A operação aceitou atendimento de outra empresa.');
        } catch (AuthorizationException) {
            $this->assertDatabaseEmpty('financial_entries');
        }

        $this->signIn($this->tenant, Role::Barber);
        $this->get($this->url())->assertOk()->assertDontSee('Registrar pagamento');
        $this->expectException(AuthorizationException::class);
        $this->runFor($this->tenant, fn () => app(RecordFinancialEntry::class)->forAppointment($local, $data));
    }

    public function test_database_enforces_only_one_payment_revenue_per_appointment(): void
    {
        $this->signIn($this->tenant);
        $appointment = $this->appointment($this->tenant);
        $data = $this->paymentData($this->tenant);
        $entry = $this->runFor($this->tenant, fn () => app(RecordFinancialEntry::class)->forAppointment($appointment, $data));

        try {
            DB::transaction(fn () => DB::table('financial_entries')->insert(array_replace(
                collect($entry->getAttributes())->except('id')->all(), ['request_id' => (string) Str::uuid()],
            )));
            self::fail('O PostgreSQL aceitou pagamento duplicado.');
        } catch (QueryException $exception) {
            $this->assertSame('23505', $exception->getCode());
        }

        $this->assertDatabaseCount('financial_entries', 1);
    }

    private function appointment(Tenant $tenant, AppointmentStatus $status = AppointmentStatus::Completed, string $price = '49.90'): Appointment
    {
        return $this->runFor($tenant, function () use ($tenant, $status, $price): Appointment {
            $branch = Branch::factory()->for($tenant)->create(['is_active' => true]);
            $customer = Customer::query()->create(['name' => 'Cliente']);
            $professional = Professional::query()->create(['name' => 'Profissional']);
            $category = ServiceCategory::query()->firstOrCreate(['name' => 'Serviços']);
            $service = Service::query()->firstOrCreate(['name' => 'Corte'], [
                'service_category_id' => $category->id, 'price' => '80.00', 'duration_minutes' => 30,
            ]);

            return Appointment::query()->create([
                'branch_id' => $branch->id,
                'customer_id' => $customer->id,
                'professional_id' => $professional->id,
                'service_id' => $service->id,
                'starts_at' => '2026-12-07 13:00:00',
                'ends_at' => '2026-12-07 13:30:00',
                'status' => $status,
                'price' => $price,
                'currency' => $tenant->currency,
            ]);
        });
    }

    private function paymentData(Tenant $tenant, string $type = 'pix'): array
    {
        return $this->runFor($tenant, fn () => [
            'financial_category_id' => FinancialCategory::query()->create(['name' => 'Atendimentos', 'type' => 'income'])->id,
            'payment_method_id' => PaymentMethod::query()->create(['name' => 'Pagamento', 'type' => $type])->id,
        ]);
    }

    private function assertInvalid(\Closure $write, string $field): void
    {
        try {
            $write();
            self::fail("A ação deveria rejeitar {$field}.");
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
        return '/painel/'.$this->tenant->slug.'/agenda';
    }
}
