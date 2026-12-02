<?php

namespace Tests\Feature\Filament;

use App\Enums\AppointmentStatus;
use App\Enums\Permission;
use App\Filament\Company\Widgets\UpcomingAppointments;
use App\Models\Appointment;
use App\Models\Branch;
use App\Models\CashSession;
use App\Models\Customer;
use App\Models\Professional;
use App\Models\Service;
use App\Models\ServiceCategory;
use App\Models\Tenant;
use App\Models\User;
use App\Services\Operations\OperationalOverview;
use App\Support\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class OperationalDashboardTest extends TestCase
{
    use RefreshDatabase, UpdatesLivewirePage;

    public function test_dashboard_shows_local_day_metrics_and_the_first_five_upcoming_appointments(): void
    {
        $this->seed(RolePermissionSeeder::class);
        $this->travelTo(CarbonImmutable::parse('2026-12-08 02:00 UTC'));
        $tenant = Tenant::factory()->create(['timezone' => 'America/Manaus']);
        $other = Tenant::factory()->create();
        $user = User::factory()->forTenant($tenant)->create()
            ->givePermissionTo(Permission::AppointmentsView->value, Permission::CashierView->value);
        $foreignUser = User::factory()->forTenant($other)->create();

        $context = app(TenantContext::class);
        $context->run($tenant, function () use ($user): void {
            $this->appointment('Antes do dia local', '2026-12-07 03:59', AppointmentStatus::Completed);
            $this->appointment('No início do dia', '2026-12-07 04:00', AppointmentStatus::Completed);
            $this->appointment('Reserva cancelada', '2026-12-08 02:01', AppointmentStatus::Canceled);
            $this->appointment('Cliente ausente', '2026-12-08 01:59', AppointmentStatus::NoShow);
            $this->appointment('Atendimento em curso', '2026-12-08 02:02', AppointmentStatus::InProgress);
            $this->appointment('Amanhã no fuso local', '2026-12-08 04:00');
            foreach ([1, 2, 3, 4, 5, 6] as $minute) {
                $this->appointment('Cliente da fila '.$minute, '2026-12-08 03:0'.$minute, AppointmentStatus::Confirmed);
            }
            $this->cashSession($user);
            $this->cashSession($user, closed: true);
        });
        $context->run($other, function () use ($foreignUser): void {
            $this->appointment('Cliente externo', '2026-12-08 03:00');
            $this->cashSession($foreignUser);
        });

        $this->actingAs($user);
        $this->get('/painel/'.$tenant->slug)->assertOk()
            ->assertSee('Agendamentos de hoje')->assertSee('Concluídos hoje')->assertSee('Cancelados e ausências')
            ->assertSee('Caixas abertos')->assertSee('Próximos atendimentos de hoje')
            ->assertSee('23:01')->assertSee('Cliente da fila 1')->assertSee('Cliente da fila 5')
            ->assertDontSee('Cliente da fila 6')->assertDontSee('Cliente externo')
            ->assertDontSee('Amanhã no fuso local')->assertDontSee('Reserva cancelada')->assertDontSee('Atendimento em curso');
        $this->get('/painel/'.$other->slug)->assertNotFound();

        $overview = app(OperationalOverview::class);
        $context->run($tenant, function () use ($overview): void {
            $counts = $overview->appointmentCounts();
            $this->assertSame(10, array_sum($counts));
            $this->assertSame(1, $counts[AppointmentStatus::Completed->value]);
            $this->assertSame(1, $counts[AppointmentStatus::Canceled->value]);
            $this->assertSame(1, $counts[AppointmentStatus::NoShow->value]);
            $this->assertSame(1, $overview->openCashSessions());
            DB::flushQueryLog();
            DB::enableQueryLog();
            try {
                $appointments = $overview->upcomingAppointments();
                $this->assertCount(1, DB::getQueryLog());
            } finally {
                DB::disableQueryLog();
                DB::flushQueryLog();
            }

            $this->assertSame(['Cliente da fila 1', 'Cliente da fila 2', 'Cliente da fila 3', 'Cliente da fila 4', 'Cliente da fila 5'],
                $appointments->pluck('customer_name')->all());
        });
    }

    public function test_module_permissions_are_independent_and_checked_on_livewire_updates(): void
    {
        $this->seed(RolePermissionSeeder::class);
        $tenant = Tenant::factory()->create();
        $agendaUser = User::factory()->forTenant($tenant)->create()->givePermissionTo(Permission::AppointmentsView->value);
        $cashUser = User::factory()->forTenant($tenant)->create()->givePermissionTo(Permission::CashierView->value);
        $withoutAccess = User::factory()->forTenant($tenant)->create();
        $url = '/painel/'.$tenant->slug;

        $page = $this->actingAs($agendaUser)->get($url)->assertOk()
            ->assertSee('Nenhum atendimento previsto para o restante do dia.')->assertDontSee('Caixas abertos');
        $this->updatePage($page, UpcomingAppointments::class, [])->assertOk();
        $agendaUser->revokePermissionTo(Permission::AppointmentsView->value);
        $this->updatePage($page, UpcomingAppointments::class, [])->assertForbidden();

        $this->actingAs($cashUser)->get($url)->assertOk()
            ->assertSee('Caixas abertos')->assertDontSee('Agendamentos de hoje')->assertDontSee('Próximos atendimentos de hoje');
        $this->actingAs($withoutAccess)->get($url)->assertOk()->assertDontSee('Operação de hoje');

        $this->expectException(AuthorizationException::class);
        app(TenantContext::class)->run($tenant, fn () => app(OperationalOverview::class)->openCashSessions());
    }

    private function appointment(string $customerName, string $start, AppointmentStatus $status = AppointmentStatus::Scheduled): void
    {
        $startsAt = CarbonImmutable::parse($start, 'UTC');
        $tenant = app(TenantContext::class)->get();
        $category = ServiceCategory::query()->firstOrCreate(['name' => 'Categoria']);
        $service = Service::query()->firstOrCreate(['name' => 'Corte'], [
            'service_category_id' => $category->id,
            'price' => '40.00',
            'duration_minutes' => 30,
        ]);

        Appointment::query()->create([
            'branch_id' => Branch::factory()->for($tenant)->create()->id,
            'customer_id' => Customer::query()->create(['name' => $customerName])->id,
            'professional_id' => Professional::query()->create(['name' => 'Profissional'])->id,
            'service_id' => $service->id,
            'starts_at' => $startsAt,
            'ends_at' => $startsAt->addMinutes(30),
            'status' => $status,
            'price' => $service->price,
            'currency' => 'BRL',
        ]);
    }

    private function cashSession(User $user, bool $closed = false): void
    {
        $session = CashSession::query()->create([
            'branch_id' => Branch::factory()->for(app(TenantContext::class)->get())->create()->id,
            'request_id' => Str::uuid()->toString(),
            'currency' => 'BRL',
            'opening_amount' => '0.00',
            'opened_by' => $user->id,
            'opened_at' => now()->subDay(),
        ]);

        if ($closed) {
            $session->forceFill([
                'closed_by' => $user->id,
                'closed_at' => now(),
                'expected_amount' => 0,
                'counted_amount' => 0,
                'difference_amount' => 0,
            ])->saveOrFail();
        }
    }
}
