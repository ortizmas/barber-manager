<?php

namespace Tests\Feature\Filament;

use App\Enums\Permission;
use App\Enums\Role;
use App\Filament\Company\Pages\FinancialReports;
use App\Models\Branch;
use App\Models\FinancialCategory;
use App\Models\PaymentMethod;
use App\Models\Tenant;
use App\Models\User;
use App\Services\Reports\FinancialReport;
use App\Support\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class FinancialReportPanelTest extends TestCase
{
    use RefreshDatabase;
    use UpdatesLivewirePage;

    private Tenant $tenant;

    private User $manager;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolePermissionSeeder::class);
        $this->tenant = Tenant::factory()->create(['timezone' => 'America/Manaus']);
        $this->manager = User::factory()->forTenant($this->tenant)->create()->assignRole(Role::Manager->value);
        $this->actingAs($this->manager);
        $this->travelTo(CarbonImmutable::parse('2026-12-07 02:00:00 UTC'));
    }

    public function test_aggregates_exact_amounts_by_currency_and_category(): void
    {
        $branch = Branch::factory()->for($this->tenant)->create();
        $income = $this->movement($branch, $this->manager, 'Vendas locais', 'income');
        $expense = $this->movement($branch, $this->manager, 'Material', 'expense');
        $this->entry($income, '9999999999.99', '2026-12-01');
        $this->entry($income, '0.02', '2026-12-31');
        $this->entry($income, '23.42', '2026-12-06', 'USD');
        $this->entry($income, '100.00', '2026-11-30');
        $this->entry($income, '150.00', '2027-01-01');
        $this->entry($expense, '0.10', '2026-12-06');
        $this->entry($expense, '50.00', '2026-12-06', attributes: [
            'voided_at' => now(), 'voided_by' => $this->manager->id, 'void_reason' => 'Duplicidade',
        ]);

        $report = app(TenantContext::class)->run($this->tenant, fn () => app(FinancialReport::class)->handle([
            'from' => '2026-12-01', 'until' => '2026-12-31',
        ]));

        $this->assertSame([
            ['currency' => 'BRL', 'income' => '10000000000.01', 'expenses' => '0.10', 'balance' => '9999999999.91'],
            ['currency' => 'USD', 'income' => '23.42', 'expenses' => '0.00', 'balance' => '23.42'],
        ], $report['realized']->map(fn ($row) => (array) $row)->all());
        $this->assertSame(['0.10', '10000000000.01', '23.42'], $report['categories']->pluck('total')->all());
        $this->get($this->url())->assertOk()->assertSee('10.000.000.000,01')->assertSee('9.999.999.999,91')->assertSee('Vendas locais');
    }

    public function test_counts_only_open_obligations_and_uses_the_tenant_date_for_overdue_amounts(): void
    {
        $branch = Branch::factory()->for($this->tenant)->create();
        $income = $this->movement($branch, $this->manager, 'Vendas', 'income');
        $expense = $this->movement($branch, $this->manager, 'Fornecedores', 'expense');
        $paid = $this->entry($expense, '66.00', '2026-12-05');
        $this->obligation($expense, '66.00', '2026-12-05', ['financial_entry_id' => $paid]);
        $this->obligation($income, '33.00', '2026-12-05', [
            'canceled_at' => now(), 'canceled_by' => $this->manager->id, 'cancel_reason' => 'Duplicidade',
        ]);
        $this->obligation($expense, '19.00', '2026-11-30');
        $this->obligation($expense, '10.10', '2026-12-01');
        $this->obligation($expense, '5.00', '2026-12-06');
        $this->obligation($income, '20.00', '2026-12-05');
        $this->obligation($income, '30.00', '2026-12-31');
        $this->obligation($income, '6.50', '2026-12-03', ['currency' => 'USD']);

        $report = app(TenantContext::class)->run($this->tenant, fn () => app(FinancialReport::class)->handle([
            'from' => '2026-12-01', 'until' => '2026-12-31', 'branch_id' => $branch->id,
        ]));

        $this->assertSame([
            ['currency' => 'BRL', 'receivable' => '50.00', 'payable' => '15.10', 'overdue_receivable' => '20.00', 'overdue_payable' => '10.10'],
            ['currency' => 'USD', 'receivable' => '6.50', 'payable' => '0.00', 'overdue_receivable' => '6.50', 'overdue_payable' => '0.00'],
        ], $report['pending']->map(fn ($row) => (array) $row)->all());
        $this->assertSame('-66.00', $report['realized']->sole()->balance);
    }

    public function test_scopes_live_filters_and_rechecks_permissions(): void
    {
        $branch = Branch::factory()->for($this->tenant)->create();
        $second = Branch::factory()->for($this->tenant)->create();
        $other = Tenant::factory()->create();
        $foreignUser = User::factory()->forTenant($other)->create();
        $foreignBranch = Branch::factory()->for($other)->create();
        $local = $this->movement($branch, $this->manager, 'Categoria principal', 'income');
        $secondary = $this->movement($second, $this->manager, 'Categoria secundaria', 'income');
        $foreign = $this->movement($foreignBranch, $foreignUser, 'Categoria externa', 'income');
        $this->entry($local, '32.38', '2026-12-06');
        $this->entry($local, '80.00', '2026-12-03');
        $this->entry($secondary, '40.00', '2026-12-06');
        $this->obligation($secondary, '51.32', '2026-12-06');
        $this->entry($foreign, '98.26', '2026-12-06');
        $this->obligation($foreign, '91.42', '2026-12-06');
        $branch->delete();

        $page = $this->get($this->url())->assertOk()->assertSee('Categoria secundaria')->assertSee('51,32')
            ->assertDontSee('Categoria externa')->assertDontSee('98,26')->assertDontSee('91,42');
        $this->get($this->url($other))->assertNotFound();
        $filters = ['data.from' => '2026-12-06', 'data.until' => '2026-12-06', 'data.branch_id' => (string) $branch->id];
        $result = $this->updatePage($page, FinancialReports::class, $filters, 'applyFilters')->assertOk();
        $html = $result->json('components.0.effects.html');
        $this->assertStringContainsString('Categoria principal', $html);
        $this->assertStringContainsString('32,38', $html);
        $this->assertStringNotContainsString('80,00', $html);
        $this->assertStringNotContainsString('51,32', $html);
        $this->assertStringNotContainsString('Categoria secundaria', $html);

        $forged = $this->updatePage($page, FinancialReports::class, ['data.branch_id' => (string) $foreignBranch->id] + $filters, 'applyFilters')->assertOk();
        $this->assertHasFilterError($forged->json('components.0.snapshot'), 'data.branch_id');
        $invalidDates = $this->updatePage($page, FinancialReports::class, ['data.until' => '2026-12-05'] + $filters, 'applyFilters')->assertOk();
        $this->assertHasFilterError($invalidDates->json('components.0.snapshot'), 'data.until');

        $this->manager->removeRole(Role::Manager->value);
        $this->manager->givePermissionTo(Permission::ReportsView->value);
        $this->get($this->url())->assertForbidden();
        $this->updatePage($page, FinancialReports::class, $filters, 'applyFilters')->assertForbidden();
        $this->manager->revokePermissionTo(Permission::ReportsView->value);
        $this->manager->givePermissionTo(Permission::FinancialView->value);
        $this->get($this->url())->assertForbidden();
        $this->manager->givePermissionTo(Permission::ReportsView->value);
        $this->get($this->url())->assertOk();
    }

    public function test_paginates_categories_without_changing_totals(): void
    {
        $branch = Branch::factory()->for($this->tenant)->create();

        foreach (range(1, 26) as $number) {
            $income = $this->movement($branch, $this->manager, sprintf('Categoria numerada %02d', $number), 'income');
            $this->entry($income, '1.20', '2026-12-06');
        }

        $page = $this->get($this->url())->assertOk()->assertSee('Categoria numerada 25')->assertSee('31,20')
            ->assertDontSee('Categoria numerada 26');
        $result = $this->updatePage($page, FinancialReports::class, [], 'nextPage')->assertOk();
        $html = $result->json('components.0.effects.html');
        $this->assertStringContainsString('Categoria numerada 26', $html);
        $this->assertStringContainsString('31,20', $html);
        $this->assertStringNotContainsString('Categoria numerada 25', $html);
    }

    public function test_financial_csv_keeps_currency_and_decimal_precision_and_sanitizes_categories(): void
    {
        $branch = Branch::factory()->for($this->tenant)->create();
        $expense = $this->movement($branch, $this->manager, '@Categoria', 'expense');
        $this->entry($expense, '9999999999.99', '2026-12-06');
        $this->entry($expense, '0.02', '2026-12-06');
        $this->entry($expense, '12.10', '2026-12-06', 'USD');
        $this->obligation($expense, '6.50', '2026-12-06');

        $this->get($this->url())->assertOk()->assertSee('Exportar CSV');
        $csv = $this->post(route('company.reports.export', ['tenant' => $this->tenant, 'report' => 'financeiro']), [
            'from' => '2026-12-06', 'until' => '2026-12-06', 'branch_id' => $branch->id,
        ])->assertOk()->assertDownload('relatorio-financeiro-2026-12-06-2026-12-06.csv')->streamedContent();

        $this->assertStringContainsString('Realizado;"Saldo realizado";;BRL;-10000000000,01', $csv);
        $this->assertStringContainsString('Realizado;Despesas;;USD;12,10', $csv);
        $this->assertStringContainsString('"Contas em aberto";"A pagar";;BRL;6,50', $csv);
        $this->assertStringContainsString('"Por categoria";"[texto] @Categoria";Despesa;BRL;10000000000,01', $csv);
        $this->assertDatabaseHas('report_exports', ['tenant_id' => $this->tenant->id, 'user_id' => $this->manager->id, 'type' => 'financeiro']);
    }

    private function assertHasFilterError(string $snapshot, string $field): void
    {
        $this->assertArrayHasKey($field, json_decode($snapshot, true, flags: JSON_THROW_ON_ERROR)['memo']['errors']);
    }

    private function movement(Branch $branch, User $user, string $name, string $type): array
    {
        $category = app(TenantContext::class)->run($branch->tenant, fn () => FinancialCategory::query()->create([
            'name' => $name,
            'type' => $type,
        ]));

        return [
            'tenant_id' => $branch->tenant_id,
            'branch_id' => $branch->id,
            'financial_category_id' => $category->id,
            'type' => $type,
            'description' => $name,
            'created_by' => $user->id,
        ];
    }

    private function entry(array $movement, string $amount, string $date, string $currency = 'BRL', array $attributes = []): int
    {
        $tenant = Tenant::query()->findOrFail($movement['tenant_id']);
        $method = app(TenantContext::class)->run($tenant, fn () => PaymentMethod::query()->firstOrCreate(['name' => 'Pix'], ['type' => 'pix']));

        return DB::table('financial_entries')->insertGetId($movement + $attributes + [
            'amount' => $amount, 'currency' => $currency, 'occurred_on' => $date,
            'request_id' => (string) Str::uuid(), 'payment_method_id' => $method->id,
        ]);
    }

    private function obligation(array $movement, string $amount, string $date, array $attributes = []): void
    {
        DB::table('financial_obligations')->insert($movement + $attributes + [
            'amount' => $amount, 'currency' => 'BRL', 'due_on' => $date, 'request_id' => (string) Str::uuid(),
        ]);
    }

    private function url(?Tenant $tenant = null): string
    {
        return '/painel/'.($tenant ?? $this->tenant)->slug.'/relatorios-financeiros';
    }
}
