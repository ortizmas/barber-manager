<?php

namespace Tests\Feature\Filament;

use App\Actions\CashSessions\CloseCashSession;
use App\Actions\CashSessions\OpenCashSession;
use App\Actions\FinancialEntries\RecordFinancialEntry;
use App\Actions\FinancialEntries\VoidFinancialEntry;
use App\Enums\Role;
use App\Filament\Company\Resources\CashSessions\Pages\CreateCashSession;
use App\Filament\Company\Resources\CashSessions\Pages\ListCashSessions;
use App\Models\Branch;
use App\Models\CashSession;
use App\Models\FinancialCategory;
use App\Models\FinancialEntry;
use App\Models\PaymentMethod;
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

class CashSessionPanelTest extends TestCase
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

    public function test_receptionist_can_open_and_close_the_unit_cash_session_from_the_panel(): void
    {
        $user = $this->signIn($this->tenant, Role::Receptionist);
        $branch = $this->branch($this->tenant);
        $page = $this->get($this->url('/abrir'))->assertOk();
        $this->updatePage($page, CreateCashSession::class, [
            'data.branch_id' => $branch->id,
            'data.opening_amount' => '25,10',
        ], 'create')->assertOk()->assertJsonStructure(['components' => [['effects' => ['redirect']]]]);

        $session = $this->inTenant(fn () => CashSession::query()->sole());
        $page = $this->get($this->url())->assertOk()->assertSee('Aberto');
        $mounted = $this->updatePage($page, ListCashSessions::class, [], 'mountAction', [
            'close', [], ['table' => true, 'recordKey' => (string) $session->id],
        ])->assertOk();
        $this->updateSnapshot($mounted->json('components.0.snapshot'), [
            'mountedActions.0.data.counted_amount' => '25',
        ], 'callMountedAction')->assertOk();

        $this->assertDatabaseHas('cash_sessions', [
            'id' => $session->id,
            'opened_by' => $user->id,
            'closed_by' => $user->id,
            'opening_amount' => '25.10',
            'expected_amount' => '25.10',
            'counted_amount' => '25.00',
            'difference_amount' => '-0.10',
            'closed_at' => '2026-12-07 14:00:00',
        ]);
    }

    public function test_only_current_cash_movements_are_counted_and_closed_sessions_are_preserved(): void
    {
        $this->signIn($this->tenant);
        $branch = $this->branch($this->tenant);
        $this->inTenant(function () use ($branch): void {
            $income = FinancialCategory::query()->create(['name' => 'Vendas', 'type' => 'income']);
            $expense = FinancialCategory::query()->create(['name' => 'Compras', 'type' => 'expense']);
            $cash = PaymentMethod::query()->create(['name' => 'Dinheiro', 'type' => 'cash']);
            $pix = PaymentMethod::query()->create(['name' => 'Pix', 'type' => 'pix']);
            $base = [
                'branch_id' => $branch->id,
                'description' => 'Movimentação',
                'type' => 'income',
                'financial_category_id' => $income->id,
                'payment_method_id' => $cash->id,
                'occurred_on' => '2026-12-07',
            ];
            $beforeOpening = $this->entry(['amount' => '30'] + $base);
            $session = $this->open($branch, '20,00');
            $sale = $this->entry(['amount' => '100,50'] + $base);
            $this->entry(['amount' => '15,25', 'financial_category_id' => $expense->id, 'type' => 'expense'] + $base);
            $canceled = $this->entry(['amount' => '9,90'] + $base);
            app(VoidFinancialEntry::class)->handle($canceled, 'Cancelado enquanto aberto');
            $nonCash = $this->entry(['amount' => '500', 'payment_method_id' => $pix->id] + $base);
            $past = $this->entry(['amount' => '500', 'occurred_on' => '2026-12-06'] + $base);
            $this->assertSame($session->id, $sale->cash_session_id);
            $this->assertNull($beforeOpening->cash_session_id);
            $this->assertNull($nonCash->cash_session_id);
            $this->assertNull($past->cash_session_id);

            $closed = app(CloseCashSession::class)->handle($session, '104,00');
            $this->assertSame('105.25', $closed->expected_amount);
            $this->assertSame('-1.25', $closed->difference_amount);
            $this->assertInvalid(fn () => app(VoidFinancialEntry::class)->handle($sale, 'Caixa fechado'), 'reason');
            $this->assertInvalid(fn () => app(CloseCashSession::class)->handle($session, '105,25'), 'data.counted_amount');
            $this->assertNull($this->entry(['amount' => '50'] + $base)->cash_session_id);
            $this->assertSame('105.25', $session->fresh()->expected_amount);
        });
    }

    public function test_opening_is_idempotent_and_database_blocks_two_open_sessions_per_unit(): void
    {
        $this->signIn($this->tenant);
        $branch = $this->branch($this->tenant);
        $this->inTenant(function () use ($branch): void {
            $action = app(OpenCashSession::class);
            $data = ['branch_id' => $branch->id, 'opening_amount' => '0'];
            $key = (string) Str::uuid();
            $first = $action->handle($data, $key);
            $this->assertSame($first->id, $action->handle($data, $key)->id);
            $this->assertInvalid(fn () => $action->handle($data, (string) Str::uuid()), 'data.branch_id');

            try {
                DB::transaction(fn () => DB::table('cash_sessions')->insert(array_replace(
                    collect($first->getAttributes())->except('id')->all(), ['request_id' => (string) Str::uuid()],
                )));
                self::fail('O banco aceitou dois caixas abertos na unidade.');
            } catch (QueryException $exception) {
                $this->assertSame('23505', $exception->getCode());
            }

            app(CloseCashSession::class)->handle($first, '0');
            $this->assertSame($first->id, $action->handle($data, $key)->id);
            $this->assertNotSame($first->id, $action->handle($data, (string) Str::uuid())->id);
        });
    }

    public function test_foreign_sessions_and_roles_without_cashier_permission_are_blocked(): void
    {
        $other = Tenant::factory()->create();
        $this->signIn($other);
        $foreignBranch = $this->branch($other, 'Unidade estrangeira');
        $foreign = app(TenantContext::class)->run($other, fn () => $this->open($foreignBranch, '10'));
        $this->signIn($this->tenant);
        $this->get($this->url())->assertOk()->assertDontSee('Unidade estrangeira');
        $this->inTenant(fn () => $this->assertInvalid(fn () => $this->open($foreignBranch, '0'), 'data.branch_id'));

        try {
            $this->inTenant(fn () => app(CloseCashSession::class)->handle($foreign, '10'));
            self::fail('O caixa de outra empresa foi alterado.');
        } catch (AuthorizationException) {
            $this->assertDatabaseHas('cash_sessions', ['id' => $foreign->id, 'closed_at' => null]);
        }

        $this->signIn($this->tenant, Role::Barber);
        $this->get($this->url())->assertForbidden();
        $this->get($this->url('/abrir'))->assertForbidden();
    }

    private function entry(array $data): FinancialEntry
    {
        return app(RecordFinancialEntry::class)->handle($data, (string) Str::uuid());
    }

    private function open(Branch $branch, string $value): CashSession
    {
        return app(OpenCashSession::class)->handle(['branch_id' => $branch->id, 'opening_amount' => $value], (string) Str::uuid());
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

    private function branch(Tenant $tenant, string $name = 'Unidade central'): Branch
    {
        return Branch::factory()->for($tenant)->create(['name' => $name, 'is_active' => true]);
    }

    private function inTenant(\Closure $call): mixed
    {
        return app(TenantContext::class)->run($this->tenant, $call);
    }

    private function signIn(Tenant $tenant, Role $role = Role::Manager): User
    {
        $user = User::factory()->forTenant($tenant)->create()->assignRole($role->value);
        $this->actingAs($user);

        return $user;
    }

    private function url(string $suffix = ''): string
    {
        return '/painel/'.$this->tenant->slug.'/caixa'.$suffix;
    }
}
