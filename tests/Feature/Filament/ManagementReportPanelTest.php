<?php

namespace Tests\Feature\Filament;

use App\Enums\AppointmentReportGrouping;
use App\Enums\AppointmentStatus;
use App\Enums\Permission;
use App\Enums\Role;
use App\Filament\Company\Pages\ManagementReports;
use App\Models\Appointment;
use App\Models\Branch;
use App\Models\Customer;
use App\Models\Professional;
use App\Models\Service;
use App\Models\ServiceCategory;
use App\Models\Tenant;
use App\Models\User;
use App\Services\Reports\AppointmentReport;
use App\Support\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class ManagementReportPanelTest extends TestCase
{
    use RefreshDatabase, UpdatesLivewirePage;

    public function test_manager_can_group_by_service_and_filter_a_local_day_and_unit(): void
    {
        $this->seed(RolePermissionSeeder::class);
        $this->travelTo(CarbonImmutable::parse('2026-12-08 02:00 UTC'));
        $tenant = Tenant::factory()->create(['timezone' => 'America/Manaus']);
        $foreign = Tenant::factory()->create();
        $branch = Branch::factory()->for($tenant)->create();
        $second = Branch::factory()->for($tenant)->create();
        $foreignBranch = Branch::factory()->for($foreign)->create();
        $context = app(TenantContext::class);

        $context->run($tenant, function () use ($branch, $second): void {
            $this->appointment($branch, 'Profissional A', 'Corte', '2026-12-07 04:00', AppointmentStatus::Completed);
            $this->appointment($branch, 'Profissional B', 'Corte', '2026-12-07 05:00', AppointmentStatus::NoShow);
            $this->appointment($branch, 'Profissional B', 'Barba', '2026-12-08 03:59', AppointmentStatus::Canceled);
            $this->appointment($branch, 'Profissional C', 'Fora do período', '2026-12-08 04:00', AppointmentStatus::Scheduled);
            $this->appointment($branch, 'Profissional D', 'Dia anterior', '2026-12-07 03:59', AppointmentStatus::Scheduled);
            $this->appointment($second, 'Profissional da outra unidade', 'Serviço da outra unidade', '2026-12-07 06:00', AppointmentStatus::Scheduled);
        });
        $context->run($foreign, fn () => $this->appointment($foreignBranch, 'Profissional externo', 'Serviço externo', '2026-12-07 08:00', AppointmentStatus::Completed));

        $manager = User::factory()->forTenant($tenant)->create()->assignRole(Role::Manager->value);
        $this->actingAs($manager);
        $page = $this->get($this->url($tenant))->assertOk()
            ->assertSee('Profissional A')->assertSee('Profissional da outra unidade')->assertDontSee('Profissional externo');

        $updates = [
            'data.from' => '2026-12-07',
            'data.until' => '2026-12-07',
            'data.branch_id' => (string) $branch->id,
            'data.grouping' => AppointmentReportGrouping::Service->value,
        ];
        $this->updatePage($page, ManagementReports::class, $updates, 'applyFilters')->assertOk()
            ->assertSee('Corte')->assertSee('Barba')->assertDontSee('Fora do período')
            ->assertDontSee('Dia anterior')->assertDontSee('Serviço externo')->assertDontSee('Serviço da outra unidade');

        $report = $context->run($tenant, fn () => app(AppointmentReport::class)->handle([
            'from' => '2026-12-07', 'until' => '2026-12-07',
            'branch_id' => $branch->id, 'grouping' => AppointmentReportGrouping::Service->value,
        ]));
        $this->assertEquals(['total' => 3, 'completed' => 1, 'canceled' => 1, 'no_show' => 1], (array) $report['summary']);
        $this->assertSame(['Corte', 'Barba'], $report['breakdown']->pluck('name')->all());
        $this->assertEquals(2, $report['breakdown']->first()->total);

        foreach ([
            'data.branch_id' => (string) $foreignBranch->id,
            'data.grouping' => 'customers',
            'data.until' => '2026-12-06',
        ] as $field => $invalid) {
            $result = $this->updatePage($page, ManagementReports::class, [$field => $invalid] + $updates, 'applyFilters')->assertOk();
            $snapshot = json_decode($result->json('components.0.snapshot'), true, flags: JSON_THROW_ON_ERROR);
            $this->assertArrayHasKey($field, $snapshot['memo']['errors']);
        }

        $this->get($this->url($foreign))->assertNotFound();
    }

    public function test_breakdown_paginates_groups_and_applying_filters_resets_the_page(): void
    {
        $this->seed(RolePermissionSeeder::class);
        $this->travelTo(CarbonImmutable::parse('2026-12-07 12:00 UTC'));
        $tenant = Tenant::factory()->create(['timezone' => 'America/Manaus']);
        $branch = Branch::factory()->for($tenant)->create();
        app(TenantContext::class)->run($tenant, function () use ($branch): void {
            foreach (range(1, 26) as $number) {
                $this->appointment($branch, sprintf('Profissional %02d', $number), 'Corte', '2026-12-07 10:00', AppointmentStatus::Completed);
            }
        });
        $manager = User::factory()->forTenant($tenant)->create()->assignRole(Role::Manager->value);
        $this->actingAs($manager);

        $page = $this->get($this->url($tenant).'?page=2')->assertOk()
            ->assertSee('Profissional 26')->assertDontSee('Profissional 01');
        $this->updatePage($page, ManagementReports::class, [], 'applyFilters')->assertOk()
            ->assertSee('Profissional 01')->assertDontSee('Profissional 26');
    }

    public function test_both_permissions_are_required_and_rechecked_by_livewire(): void
    {
        $this->seed(RolePermissionSeeder::class);
        $tenant = Tenant::factory()->create();
        $reportOnly = User::factory()->forTenant($tenant)->create()->givePermissionTo(Permission::ReportsView->value);
        $agendaOnly = User::factory()->forTenant($tenant)->create()->assignRole(Role::Receptionist->value);
        $manager = User::factory()->forTenant($tenant)->create()->givePermissionTo(
            Permission::ReportsView->value, Permission::AppointmentsView->value,
        );

        $this->actingAs($reportOnly)->get($this->url($tenant))->assertForbidden();
        $this->actingAs($agendaOnly)->get($this->url($tenant))->assertForbidden();
        $page = $this->actingAs($manager)->get($this->url($tenant))->assertOk()->assertSee('Nenhum agendamento para o período e a unidade.');
        $manager->revokePermissionTo(Permission::ReportsView->value);
        $this->updatePage($page, ManagementReports::class, [], 'applyFilters')->assertForbidden();
    }

    public function test_csv_uses_applied_filters_and_exports_every_matching_group_with_audit(): void
    {
        $this->seed(RolePermissionSeeder::class);
        $this->travelTo(CarbonImmutable::parse('2026-12-07 12:00 UTC'));
        $tenant = Tenant::factory()->create(['timezone' => 'America/Manaus']);
        $foreign = Tenant::factory()->create();
        $branch = Branch::factory()->for($tenant)->create();
        $other = Branch::factory()->for($foreign)->create();
        $context = app(TenantContext::class);
        $context->run($tenant, function () use ($branch): void {
            foreach (range(1, 26) as $number) {
                $this->appointment($branch, sprintf('Profissional %02d', $number), 'Corte', '2026-12-07 10:00', AppointmentStatus::Completed);
            }
            $this->appointment($branch, ' =1+1', 'Corte', '2026-12-07 10:00', AppointmentStatus::Confirmed);
            $this->appointment($branch, 'Fora do filtro', 'Corte', '2026-12-08 04:00', AppointmentStatus::Confirmed);
        });
        $context->run($foreign, fn () => $this->appointment($other, 'Profissional externo', 'Corte', '2026-12-07 10:00', AppointmentStatus::Completed));
        $exportUrl = route('company.reports.export', ['tenant' => $tenant, 'report' => 'gerencial']);
        $manager = User::factory()->forTenant($tenant)->create()->givePermissionTo(
            Permission::ReportsView->value, Permission::AppointmentsView->value,
        );
        $filters = ['from' => '2026-12-07', 'until' => '2026-12-07', 'branch_id' => $branch->id, 'grouping' => 'professional'];

        $this->postJson($exportUrl, $filters)->assertForbidden();
        $this->actingAs($manager)->get($this->url($tenant))->assertOk()->assertDontSee('Exportar CSV');
        $this->postJson($exportUrl, $filters)->assertForbidden();
        $manager->givePermissionTo(Permission::ReportsExport->value);

        $this->app->instance('env', 'local');
        try {
            $this->post($exportUrl, $filters)->assertStatus(419);
        } finally {
            $this->app->instance('env', 'testing');
        }

        $page = $this->get($this->url($tenant))->assertOk()->assertSee('Exportar CSV');
        $result = $this->updatePage($page, ManagementReports::class, [
            'data.from' => $filters['from'], 'data.until' => $filters['until'],
        ], 'applyFilters')->assertOk();
        $this->assertStringContainsString('name="from" value="2026-12-07"', $result->json('components.0.effects.html'));
        $this->get($exportUrl)->assertMethodNotAllowed();
        $this->postJson($exportUrl, ['branch_id' => $other->id] + $filters)->assertUnprocessable()->assertJsonValidationErrors('data.branch_id');
        $this->postJson(route('company.reports.export', ['tenant' => $foreign, 'report' => 'gerencial']), $filters)->assertForbidden();
        $this->assertDatabaseEmpty('report_exports');

        $response = $this->post($exportUrl, $filters + ['tenant_id' => $foreign->id])->assertOk()
            ->assertDownload('relatorio-gerencial-2026-12-07-2026-12-07.csv')
            ->assertHeader('Content-Type', 'text/csv; charset=UTF-8')
            ->assertHeader('Cache-Control', 'no-store, private');
        $this->assertFalse($context->has());
        $csv = $response->streamedContent();
        $this->assertStringStartsWith("\xEF\xBB\xBF".'Profissional;Agendamentos;Concluídos;Cancelados;Ausências', $csv);
        $this->assertStringContainsString('Total;27;26;0;0', $csv);
        $this->assertStringContainsString('Profissional 26";1;1;0;0', $csv);
        $this->assertStringContainsString('"[texto]  =1+1";1;0;0;0', $csv);
        $this->assertStringNotContainsString('Fora do filtro', $csv);
        $this->assertStringNotContainsString('Profissional externo', $csv);
        $this->assertDatabaseHas('report_exports', ['tenant_id' => $tenant->id, 'user_id' => $manager->id, 'type' => 'gerencial']);
        $audit = DB::table('report_exports')->sole();
        $this->assertEquals($filters, json_decode($audit->filters, true, flags: JSON_THROW_ON_ERROR));
    }

    private function url(Tenant $tenant): string
    {
        return '/painel/'.$tenant->slug.'/relatorios-gerenciais';
    }

    private function appointment(Branch $branch, string $professional, string $service, string $start, AppointmentStatus $status): void
    {
        $startsAt = CarbonImmutable::parse($start, 'UTC');
        $category = ServiceCategory::query()->firstOrCreate(['name' => 'Categoria']);
        $serviceRecord = Service::query()->firstOrCreate(['name' => $service], [
            'service_category_id' => $category->id, 'price' => '40.00', 'duration_minutes' => 30,
        ]);

        Appointment::query()->create([
            'branch_id' => $branch->id,
            'customer_id' => Customer::query()->create(['name' => 'Cliente'])->id,
            'professional_id' => Professional::query()->firstOrCreate(['name' => $professional])->id,
            'service_id' => $serviceRecord->id,
            'starts_at' => $startsAt,
            'ends_at' => $startsAt->addMinutes(30),
            'status' => $status,
            'price' => $serviceRecord->price,
            'currency' => 'BRL',
        ]);
    }
}
