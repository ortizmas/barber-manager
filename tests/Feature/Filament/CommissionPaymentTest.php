<?php

namespace Tests\Feature\Filament;

use App\Actions\CashSessions\CloseCashSession;
use App\Actions\CashSessions\OpenCashSession;
use App\Actions\Commissions\ConfigureCommissionRate;
use App\Actions\FinancialEntries\RecordFinancialEntry;
use App\Actions\FinancialEntries\VoidFinancialEntry;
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
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class CommissionPaymentTest extends TestCase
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

    public function test_manager_can_pay_a_commission_from_the_panel_and_keep_its_original_currency(): void
    {
        $actor = $this->signIn($this->tenant);
        [$commission, $data] = $this->fixture($this->tenant);
        $this->tenant->update(['currency' => 'USD']);

        $page = $this->get($this->url())->assertOk()->assertSee('Pendente');
        $modal = $this->updatePage($page, ListCommissions::class, [], 'mountAction', [
            'pay', [], ['table' => true, 'recordKey' => (string) $commission->id],
        ])->assertOk();
        $this->updateSnapshot($modal->json('components.0.snapshot'), [
            'mountedActions.0.data.financial_category_id' => $data['financial_category_id'],
            'mountedActions.0.data.payment_method_id' => $data['payment_method_id'],
            'mountedActions.0.data.amount' => '1',
        ], 'callMountedAction')->assertOk();

        $this->assertDatabaseHas('financial_entries', $data + [
            'tenant_id' => $this->tenant->id,
            'commission_id' => $commission->id,
            'type' => 'expense',
            'amount' => '20.00',
            'currency' => 'BRL',
            'created_by' => $actor->id,
            'occurred_on' => '2026-12-07',
        ]);
        $this->get($this->url())->assertOk()->assertSee('Paga')->assertDontSee('Registrar pagamento');
    }

    public function test_cash_payment_is_counted_once_and_cannot_be_voided_directly(): void
    {
        $this->signIn($this->tenant);
        [$commission, $data] = $this->fixture($this->tenant, 'cash');

        $this->runFor($this->tenant, function () use ($commission, $data): void {
            $record = app(RecordFinancialEntry::class);
            $this->assertInvalid(fn () => $record->forCommission($commission, $data), 'data.payment_method_id');
            $this->assertDatabaseMissing('financial_entries', ['commission_id' => $commission->id]);

            $session = app(OpenCashSession::class)->handle([
                'branch_id' => $commission->financialEntry->branch_id, 'opening_amount' => '50',
            ], (string) Str::uuid());
            $expense = $record->forCommission($commission, $data);
            $this->assertSame($session->id, $expense->cash_session_id);
            $this->assertInvalid(fn () => $record->forCommission($commission, $data), 'data.payment_method_id');
            $this->assertInvalid(fn () => app(VoidFinancialEntry::class)->handle($expense, 'Tentativa'), 'reason');
            $closed = app(CloseCashSession::class)->handle($session, '30');
            $this->assertSame('30.00', $closed->expected_amount);
            $this->assertSame('0.00', $closed->difference_amount);
            $this->assertDatabaseCount('financial_entries', 2);
        });
    }

    public function test_foreign_and_inactive_options_are_rejected_and_pay_requires_financial_permission(): void
    {
        $other = Tenant::factory()->create();
        $this->signIn($other);
        [$foreign, $foreignData] = $this->fixture($other);
        $this->signIn($this->tenant);
        [$local, $data] = $this->fixture($this->tenant);
        $this->get($this->url())->assertOk()->assertDontSee('Profissional externo');

        $this->runFor($this->tenant, function () use ($local, $data, $foreignData): void {
            $record = app(RecordFinancialEntry::class);
            foreach ($foreignData as $field => $value) {
                $this->assertInvalid(fn () => $record->forCommission($local, [$field => $value] + $data), 'data.'.$field);
            }
            PaymentMethod::query()->whereKey($data['payment_method_id'])->update(['is_active' => false]);
            $this->assertInvalid(fn () => $record->forCommission($local, $data), 'data.payment_method_id');
        });

        try {
            $this->runFor($this->tenant, fn () => app(RecordFinancialEntry::class)->forCommission($foreign, $data));
            self::fail('A operação aceitou comissão de outra empresa.');
        } catch (AuthorizationException) {
            $this->assertDatabaseMissing('financial_entries', ['commission_id' => $foreign->id]);
        }

        $user = User::factory()->forTenant($this->tenant)->create();
        $user->givePermissionTo(Permission::CommissionsView->value, Permission::CommissionsManage->value);
        $this->actingAs($user);
        $this->get($this->url())->assertOk()->assertDontSee('Registrar pagamento');
        $this->expectException(AuthorizationException::class);
        $this->runFor($this->tenant, fn () => app(RecordFinancialEntry::class)->forCommission($local, $data));
    }

    public function test_database_blocks_mismatched_values_and_duplicate_payments(): void
    {
        $this->signIn($this->tenant);
        [$commission, $data] = $this->fixture($this->tenant);
        $entry = $this->runFor($this->tenant, fn () => app(RecordFinancialEntry::class)->forCommission($commission, $data));

        foreach ([
            [fn () => DB::table('financial_entries')->where('id', $entry->id)->update(['amount' => '20.01']), '23503'],
            [fn () => DB::table('financial_entries')->insert(array_replace(
                collect($entry->getAttributes())->except('id')->all(), ['request_id' => (string) Str::uuid()],
            )), '23505'],
        ] as [$write, $code]) {
            try {
                DB::transaction($write);
                self::fail('O PostgreSQL aceitou um pagamento inválido.');
            } catch (QueryException $exception) {
                $this->assertSame($code, $exception->getCode());
            }
        }

        $this->assertDatabaseHas('financial_entries', ['id' => $entry->id, 'amount' => '20.00']);
    }

    private function fixture(Tenant $tenant, string $method = 'pix'): array
    {
        return $this->runFor($tenant, function () use ($tenant, $method): array {
            $branch = Branch::factory()->for($tenant)->create(['is_active' => true]);
            $professional = Professional::query()->create([
                'name' => $tenant->is($this->tenant) ? 'Profissional local' : 'Profissional externo',
            ]);
            app(ConfigureCommissionRate::class)->handle(['professional_id' => $professional->id, 'rate' => '25']);
            $customer = Customer::query()->create(['name' => 'Cliente']);
            $serviceCategory = ServiceCategory::query()->create(['name' => 'Serviços']);
            $service = Service::query()->create([
                'service_category_id' => $serviceCategory->id,
                'name' => 'Corte',
                'price' => '80.00',
                'duration_minutes' => 30,
            ]);
            $appointment = Appointment::query()->create([
                'branch_id' => $branch->id,
                'customer_id' => $customer->id,
                'professional_id' => $professional->id,
                'service_id' => $service->id,
                'starts_at' => '2026-12-07 13:00:00',
                'ends_at' => '2026-12-07 13:30:00',
                'price' => '80.00',
                'currency' => $tenant->currency,
                'status' => AppointmentStatus::Completed,
            ]);
            app(RecordFinancialEntry::class)->forAppointment($appointment, [
                'financial_category_id' => FinancialCategory::query()->create(['name' => 'Receitas', 'type' => 'income'])->id,
                'payment_method_id' => PaymentMethod::query()->create(['name' => 'Pix', 'type' => 'pix'])->id,
            ]);

            return [Commission::query()->sole(), [
                'financial_category_id' => FinancialCategory::query()->create(['name' => 'Comissões', 'type' => 'expense'])->id,
                'payment_method_id' => PaymentMethod::query()->create(['name' => 'Quitação de comissão', 'type' => $method])->id,
            ]];
        });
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

    private function signIn(Tenant $tenant): User
    {
        $user = User::factory()->forTenant($tenant)->create()->assignRole(Role::Manager->value);
        $this->actingAs($user);

        return $user;
    }

    private function url(): string
    {
        return '/painel/'.$this->tenant->slug.'/comissoes';
    }
}
