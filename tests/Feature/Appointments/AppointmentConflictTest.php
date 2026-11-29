<?php

namespace Tests\Feature\Appointments;

use App\Actions\Appointments\BookAppointment;
use App\Enums\AppointmentStatus;
use App\Enums\Role;
use App\Models\Appointment;
use App\Models\Branch;
use App\Models\Customer;
use App\Models\Professional;
use App\Models\ScheduleBlock;
use App\Models\Service;
use App\Models\ServiceCategory;
use App\Models\Tenant;
use App\Models\User;
use App\Models\WorkSchedule;
use App\Services\Availability\FindAvailableSlots;
use App\Support\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class AppointmentConflictTest extends TestCase
{
    use RefreshDatabase;

    public function test_database_rejects_overlaps_across_units_but_allows_adjacent_and_independent_appointments(): void
    {
        $tenant = Tenant::factory()->create();
        $data = $this->appointmentData($tenant);
        $otherBranch = Branch::factory()->for($tenant)->create();
        $otherProfessional = app(TenantContext::class)->run($tenant, fn () => Professional::query()->create(['name' => 'Outro']));
        $first = array_replace($data, ['status' => AppointmentStatus::Confirmed->value]);
        DB::table('appointments')->insert($first);

        $overlapping = array_replace($data, [
            'branch_id' => $otherBranch->id,
            'starts_at' => '2026-12-07 13:15:00',
            'ends_at' => '2026-12-07 13:45:00',
        ]);
        $this->assertDatabaseConflict(fn () => DB::table('appointments')->insert($overlapping));

        DB::table('appointments')->insert(array_replace($overlapping, [
            'starts_at' => '2026-12-07 13:30:00',
            'ends_at' => '2026-12-07 14:00:00',
        ]));
        DB::table('appointments')->insert(array_replace($overlapping, ['professional_id' => $otherProfessional->id]));
        DB::table('appointments')->insert($this->appointmentData(Tenant::factory()->create()));
        $this->assertDatabaseCount('appointments', 4);
    }

    public function test_database_and_availability_agree_on_which_statuses_occupy_the_period(): void
    {
        $tenant = Tenant::factory()->create(['timezone' => 'UTC']);
        $this->signIn($tenant, Role::Manager);
        $data = $this->appointmentData($tenant);
        $expected = [
            AppointmentStatus::Scheduled->value => true,
            AppointmentStatus::Confirmed->value => true,
            AppointmentStatus::InProgress->value => true,
            AppointmentStatus::Completed->value => true,
            AppointmentStatus::Canceled->value => false,
            AppointmentStatus::NoShow->value => false,
        ];
        $appointmentId = DB::table('appointments')->insertGetId($data);

        app(TenantContext::class)->run($tenant, function () use ($data, $expected, $appointmentId): void {
            $this->travelTo(CarbonImmutable::parse('2026-12-07 12:00:00 UTC'));
            $this->shift($data);
            $otherBranch = Branch::factory()->for(Tenant::query()->findOrFail($data['tenant_id']))->create();

            foreach ($expected as $status => $occupies) {
                DB::table('appointments')->where('id', $appointmentId)->update([
                    'status' => $status,
                    'branch_id' => $otherBranch->id,
                ]);
                $slots = app(FindAvailableSlots::class)->handle($data['branch_id'], $data['service_id'], '2026-12-07');
                $this->assertSame(
                    $occupies ? ['13:30'] : ['13:00', '13:15', '13:30'],
                    array_map(fn (array $slot): string => $slot['starts_at']->format('H:i'), $slots),
                    $status,
                );

                if ($occupies) {
                    $this->assertDatabaseConflict(fn () => DB::table('appointments')->insert($data));
                }
            }

            $second = DB::table('appointments')->insertGetId($data);
            $this->assertDatabaseConflict(fn () => DB::table('appointments')->where('id', $appointmentId)
                ->update(['status' => AppointmentStatus::Scheduled->value]));
            $this->assertDatabaseHas('appointments', ['id' => $second, 'status' => AppointmentStatus::Scheduled->value]);
        });
    }

    public function test_booking_revalidates_a_slot_and_saves_the_current_price_and_duration(): void
    {
        $tenant = Tenant::factory()->create(['timezone' => 'UTC', 'currency' => 'BRL']);
        $this->signIn($tenant, Role::Receptionist);
        $this->travelTo(CarbonImmutable::parse('2026-12-07 12:00:00 UTC'));
        $data = $this->appointmentData($tenant);

        app(TenantContext::class)->run($tenant, function () use ($data): void {
            $this->shift($data);
            $service = Service::query()->findOrFail($data['service_id']);
            $service->update(['price' => '55.50', 'duration_minutes' => 45]);

            $appointment = $this->book($data, '2026-12-07 13:00:00 UTC');

            $this->assertSame('55.50', $appointment->price);
            $this->assertSame('BRL', $appointment->currency);
            $this->assertSame('13:45', $appointment->ends_at->format('H:i'));
            $this->assertSame(AppointmentStatus::Scheduled, $appointment->status);

            $this->assertBookingRejected($data, '2026-12-07 13:15:00 UTC', 'starts_at');
            $this->assertDatabaseCount('appointments', 1);
        });
    }

    public function test_booking_rejects_blocked_slots_inactive_customers_and_foreign_ids(): void
    {
        $tenant = Tenant::factory()->create(['timezone' => 'UTC']);
        $this->signIn($tenant, Role::Manager);
        $this->travelTo(CarbonImmutable::parse('2026-12-07 12:00:00 UTC'));
        $data = $this->appointmentData($tenant);
        $foreign = $this->appointmentData(Tenant::factory()->create());

        app(TenantContext::class)->run($tenant, function () use ($data, $foreign): void {
            $this->shift($data);
            ScheduleBlock::query()->create([
                'branch_id' => $data['branch_id'],
                'starts_at' => '2026-12-07 13:00:00',
                'ends_at' => '2026-12-07 13:30:00',
            ]);

            $this->assertBookingRejected($data, '2026-12-07 13:00:00 UTC', 'starts_at');
            $this->assertBookingRejected(array_replace($data, ['customer_id' => $foreign['customer_id']]), '2026-12-07 13:30:00 UTC', 'customer_id');
            $this->assertBookingRejected(array_replace($data, ['service_id' => $foreign['service_id']]), '2026-12-07 13:30:00 UTC', 'service_id');
            $this->assertBookingRejected(array_replace($data, ['professional_id' => $foreign['professional_id']]), '2026-12-07 13:30:00 UTC', 'starts_at');
            $this->assertBookingRejected(array_replace($data, ['branch_id' => $foreign['branch_id']]), '2026-12-07 13:30:00 UTC', 'starts_at');

            Customer::query()->whereKey($data['customer_id'])->update(['is_active' => false]);
            $this->assertBookingRejected($data, '2026-12-07 13:30:00 UTC', 'customer_id');
            $this->assertDatabaseEmpty('appointments');
        });
    }

    public function test_booking_requires_manage_permission(): void
    {
        $tenant = Tenant::factory()->create();
        $this->signIn($tenant, Role::Barber);
        $data = $this->appointmentData($tenant);

        $this->expectException(AuthorizationException::class);

        app(TenantContext::class)->run($tenant, fn () => $this->book($data, '2026-12-07 13:00:00 UTC'));
    }

    public function test_competing_postgresql_connections_wait_and_reject_the_second_booking(): void
    {
        config(['database.connections.competitor' => array_replace(DB::connection()->getConfig(), ['name' => 'competitor'])]);
        $winner = DB::connection('competitor');
        [$tenant, $data] = DB::usingConnection('competitor', fn (): array => $winner->transaction(function (): array {
            $tenant = Tenant::factory()->create();

            return [$tenant, $this->appointmentData($tenant)];
        }));

        try {
            $winner->beginTransaction();
            $winner->table('appointments')->insert($data);

            try {
                $loser = DB::connection();
                $loser->transaction(function () use ($loser, $data): void {
                    $loser->statement("SET LOCAL lock_timeout = '250ms'");
                    $loser->table('appointments')->insert($data);
                });
                self::fail('A conexão concorrente concluiu a gravação antes da primeira.');
            } catch (QueryException $exception) {
                $this->assertSame('55P03', $exception->getCode());
            }

            $winner->commit();

            $this->assertDatabaseConflict(fn () => DB::table('appointments')->insert($data));
            $this->assertDatabaseCount('appointments', 1);
        } finally {
            $winner->rollBack(0);
            foreach (['appointments', 'services', 'service_categories', 'professionals', 'customers', 'branches'] as $table) {
                $winner->table($table)->where('tenant_id', $tenant->id)->delete();
            }
            $winner->table('tenants')->where('id', $tenant->id)->delete();
            DB::purge('competitor');
        }
    }

    private function assertDatabaseConflict(\Closure $write): void
    {
        try {
            DB::transaction($write);
            self::fail('O PostgreSQL aceitou o conflito.');
        } catch (QueryException $exception) {
            $this->assertSame('23P01', $exception->getCode());
        }
    }

    private function assertBookingRejected(array $data, string $startsAt, string $field): void
    {
        try {
            $this->book($data, $startsAt);
            self::fail('A Action aceitou um agendamento inválido.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey($field, $exception->errors());
        }
    }

    private function book(array $data, string $startsAt): Appointment
    {
        return app(BookAppointment::class)->handle(
            $data['branch_id'],
            $data['customer_id'],
            $data['professional_id'],
            $data['service_id'],
            CarbonImmutable::parse($startsAt),
        );
    }

    private function shift(array $data): void
    {
        WorkSchedule::query()->create([
            'branch_id' => $data['branch_id'],
            'professional_id' => $data['professional_id'],
            'weekday' => 1,
            'starts_at' => '13:00',
            'ends_at' => '14:00',
            'is_active' => true,
        ]);
    }

    private function signIn(Tenant $tenant, Role $role): void
    {
        $this->seed(RolePermissionSeeder::class);
        $user = User::factory()->forTenant($tenant)->create();
        $user->assignRole($role->value);
        $this->actingAs($user);
    }

    private function appointmentData(Tenant $tenant): array
    {
        return app(TenantContext::class)->run($tenant, function () use ($tenant): array {
            $branch = Branch::factory()->for($tenant)->create();
            $customer = Customer::query()->create(['name' => 'Cliente']);
            $professional = Professional::query()->create(['name' => 'Profissional']);
            $category = ServiceCategory::query()->create(['name' => 'Categoria']);
            $service = Service::query()->create([
                'service_category_id' => $category->id,
                'name' => 'Corte',
                'price' => '49.90',
                'duration_minutes' => 30,
            ]);
            $professional->services()->attach($service->id, ['tenant_id' => $tenant->id]);

            return [
                'tenant_id' => $tenant->id,
                'branch_id' => $branch->id,
                'customer_id' => $customer->id,
                'professional_id' => $professional->id,
                'service_id' => $service->id,
                'starts_at' => '2026-12-07 13:00:00',
                'ends_at' => '2026-12-07 13:30:00',
                'price' => $service->price,
                'currency' => $tenant->currency,
            ];
        });
    }
}
