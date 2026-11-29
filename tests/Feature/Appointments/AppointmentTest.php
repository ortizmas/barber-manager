<?php

namespace Tests\Feature\Appointments;

use App\Enums\AppointmentStatus;
use App\Enums\Role;
use App\Exceptions\TenantNotResolvedException;
use App\Models\Appointment;
use App\Models\Branch;
use App\Models\Customer;
use App\Models\Professional;
use App\Models\Service;
use App\Models\ServiceCategory;
use App\Models\Tenant;
use App\Models\User;
use App\Support\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Tests\TestCase;

class AppointmentTest extends TestCase
{
    use RefreshDatabase;

    public function test_appointment_preserves_utc_timing_and_agreed_price_after_catalogue_changes(): void
    {
        $tenant = Tenant::factory()->create(['currency' => 'BRL']);
        $other = Tenant::factory()->create();
        $data = $this->appointmentData($tenant);

        app(TenantContext::class)->run($tenant, function () use ($tenant, $other, $data): void {
            $start = CarbonImmutable::parse('2026-12-09 10:00:00', 'America/Manaus');
            $appointment = Appointment::query()->create(array_replace($data, [
                'tenant_id' => $other->id,
                'starts_at' => $start,
                'ends_at' => $start->addMinutes(45),
            ]));

            $this->assertSame($tenant->id, $appointment->tenant_id);
            $this->assertSame(AppointmentStatus::Scheduled, $appointment->status);

            $appointment->service->update(['price' => '65.00', 'duration_minutes' => 60, 'is_active' => false]);
            $appointment->professional->services()->detach($appointment->service_id);
            $appointment->branch->delete();
            $tenant->update(['currency' => 'USD']);

            $reloaded = Appointment::query()->with('branch', 'customer', 'professional', 'service')->sole();
            $this->assertSame('2026-12-09 14:00:00', $reloaded->starts_at->toDateTimeString());
            $this->assertSame('2026-12-09 14:45:00', $reloaded->ends_at->toDateTimeString());
            $this->assertSame('UTC', $reloaded->starts_at->timezoneName);
            $this->assertSame('49.90', $reloaded->price);
            $this->assertSame('BRL', $reloaded->currency);
            $this->assertTrue($reloaded->branch->trashed());
            $this->assertSame($data['customer_id'], $reloaded->customer->id);
            $this->assertSame($data['professional_id'], $reloaded->professional->id);
            $this->assertSame($data['service_id'], $reloaded->service->id);
            $this->assertFalse($reloaded->service->is_active);
        });
    }

    public function test_scope_and_policy_restrict_access_to_the_current_company_and_role(): void
    {
        $this->seed(RolePermissionSeeder::class);
        $tenant = Tenant::factory()->create();
        $other = Tenant::factory()->create();
        $local = $this->appointment($tenant);
        $foreign = $this->appointment($other);
        $viewer = User::factory()->forTenant($tenant)->create()->assignRole(Role::Barber->value);
        $manager = User::factory()->forTenant($tenant)->create()->assignRole(Role::Manager->value);
        $outsider = User::factory()->forTenant($other)->create()->assignRole(Role::Owner->value);

        $this->assertSame(0, Appointment::query()->count());
        $this->assertFalse(Gate::forUser($manager)->allows('viewAny', Appointment::class));

        app(TenantContext::class)->run($tenant, function () use ($local, $foreign, $viewer, $manager, $outsider): void {
            $this->assertSame($local->id, Appointment::query()->sole()->id);
            $this->assertNull(Appointment::query()->find($foreign->id));

            $this->assertTrue(Gate::forUser($viewer)->allows('view', $local));
            $this->assertFalse(Gate::forUser($viewer)->allows('create', Appointment::class));
            $this->assertFalse(Gate::forUser($viewer)->allows('update', $local));
            $this->assertFalse(Gate::forUser($viewer)->allows('view', $foreign));

            $this->assertTrue(Gate::forUser($manager)->allows('create', Appointment::class));
            $this->assertTrue(Gate::forUser($manager)->allows('update', $local));
            $this->assertFalse(Gate::forUser($manager)->allows('update', $foreign));
            $this->assertFalse(Gate::forUser($manager)->allows('delete', $local));
            $this->assertFalse(Gate::forUser($outsider)->allows('viewAny', Appointment::class));
        });

        $this->expectException(TenantNotResolvedException::class);
        Appointment::query()->create($local->getAttributes());
    }

    public function test_database_rejects_all_cross_company_references(): void
    {
        $tenant = Tenant::factory()->create();
        $other = Tenant::factory()->create();
        $data = $this->appointmentData($tenant) + ['tenant_id' => $tenant->id];
        $foreign = $this->appointmentData($other);

        foreach (['branch_id', 'customer_id', 'professional_id', 'service_id'] as $key) {
            $this->assertInsertRejected(array_replace($data, [$key => $foreign[$key]]), '23503');
        }

        $this->assertDatabaseEmpty('appointments');
    }

    public function test_database_rejects_invalid_time_status_price_and_currency(): void
    {
        $tenant = Tenant::factory()->create();
        $data = $this->appointmentData($tenant) + ['tenant_id' => $tenant->id];

        foreach ([
            ['ends_at' => $data['starts_at']],
            ['ends_at' => '2026-12-09 13:59:00'],
            ['status' => 'unknown'],
            ['price' => '-0.01'],
            ['price' => 'NaN'],
            ['currency' => 'brl'],
        ] as $invalid) {
            $this->assertInsertRejected(array_replace($data, $invalid), '23514');
        }

        $this->assertDatabaseEmpty('appointments');
    }

    public function test_persisted_statuses_match_the_appointment_enum(): void
    {
        $tenant = Tenant::factory()->create();
        $data = $this->appointmentData($tenant) + ['tenant_id' => $tenant->id];
        $id = DB::table('appointments')->insertGetId($data);

        $this->assertDatabaseHas('appointments', ['id' => $id, 'status' => AppointmentStatus::Scheduled->value]);

        foreach (AppointmentStatus::cases() as $status) {
            DB::table('appointments')->where('id', $id)->update(['status' => $status->value]);
            $actual = app(TenantContext::class)->run($tenant, fn () => Appointment::query()->findOrFail($id)->status);
            $this->assertSame($status, $actual);
        }
    }

    private function assertInsertRejected(array $data, string $expectedCode): void
    {
        try {
            DB::transaction(fn () => DB::table('appointments')->insert($data));
            self::fail('O PostgreSQL aceitou um agendamento inválido.');
        } catch (QueryException $exception) {
            $this->assertSame($expectedCode, $exception->getCode());
        }
    }

    private function appointment(Tenant $tenant): Appointment
    {
        $data = $this->appointmentData($tenant);

        return app(TenantContext::class)->run($tenant, fn () => Appointment::query()->create($data));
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
                'duration_minutes' => 45,
            ]);
            $professional->services()->attach($service->id, ['tenant_id' => $tenant->id]);

            return [
                'branch_id' => $branch->id,
                'customer_id' => $customer->id,
                'professional_id' => $professional->id,
                'service_id' => $service->id,
                'starts_at' => '2026-12-09 14:00:00',
                'ends_at' => '2026-12-09 14:45:00',
                'price' => $service->price,
                'currency' => $tenant->currency,
            ];
        });
    }
}
