<?php

namespace Tests\Feature\Appointments;

use App\Actions\Appointments\ChangeAppointmentStatus;
use App\Enums\AppointmentStatus;
use App\Enums\Role;
use App\Models\Appointment;
use App\Models\AppointmentStatusChange;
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
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Tests\TestCase;

class ChangeAppointmentStatusTest extends TestCase
{
    use RefreshDatabase;

    private Tenant $tenant;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolePermissionSeeder::class);
        $this->tenant = Tenant::factory()->create();
        $this->travelTo(CarbonImmutable::parse('2026-12-07 13:00:00 UTC'));
    }

    public function test_start_and_completion_preserve_appointment_and_record_the_operator_and_transition(): void
    {
        $actor = $this->signIn(Role::Receptionist);
        $appointment = $this->appointment($this->tenant, AppointmentStatus::Confirmed);

        $this->inTenant(function () use ($actor, $appointment): void {
            $action = app(ChangeAppointmentStatus::class);
            $started = $action->handle($appointment, AppointmentStatus::InProgress);

            $this->assertSame(AppointmentStatus::InProgress, $started->status);
            $this->assertDatabaseHas('appointment_status_changes', [
                'tenant_id' => $this->tenant->id,
                'appointment_id' => $appointment->id,
                'branch_id' => $appointment->branch_id,
                'actor_id' => $actor->id,
                'previous_status' => AppointmentStatus::Confirmed->value,
                'new_status' => AppointmentStatus::InProgress->value,
                'occurred_at' => '2026-12-07 13:00:00',
            ]);

            $this->travel(35)->minutes();
            $finished = $action->handle($started, AppointmentStatus::Completed);

            $this->assertSame(AppointmentStatus::Completed, $finished->status);
            $this->assertTrue($finished->starts_at->equalTo($appointment->starts_at));
            $this->assertSame($appointment->price, $finished->price);
            $this->assertSame(1, Appointment::query()->occupying()->count());
            $this->assertDatabaseHas('appointment_status_changes', [
                'appointment_id' => $appointment->id,
                'actor_id' => $actor->id,
                'previous_status' => AppointmentStatus::InProgress->value,
                'new_status' => AppointmentStatus::Completed->value,
                'occurred_at' => '2026-12-07 13:35:00',
            ]);
            $this->assertDatabaseCount('appointment_status_changes', 2);
        });
    }

    public function test_invalid_or_stale_transitions_do_not_change_the_period_or_duplicate_the_history(): void
    {
        $this->signIn(Role::Manager);
        $appointment = $this->appointment($this->tenant);

        $this->inTenant(function () use ($appointment): void {
            $action = app(ChangeAppointmentStatus::class);

            $this->assertInvalid($appointment, AppointmentStatus::Completed);
            $this->assertInvalid($appointment, AppointmentStatus::NoShow);
            $this->assertInvalid($appointment, AppointmentStatus::Canceled);
            $this->assertDatabaseEmpty('appointment_status_changes');

            $this->travel(30)->minutes();
            $absent = $action->handle($appointment, AppointmentStatus::NoShow);
            $this->assertSame(AppointmentStatus::NoShow, $absent->status);
            $this->assertSame(0, Appointment::query()->occupying()->count());

            $this->assertInvalid($appointment, AppointmentStatus::InProgress);
            $this->assertInvalid($appointment, AppointmentStatus::NoShow);
            $this->assertDatabaseCount('appointment_status_changes', 1);
        });
    }

    public function test_appointment_write_rolls_back_if_the_history_cannot_be_saved(): void
    {
        $this->signIn(Role::Manager);
        $appointment = $this->appointment($this->tenant);
        AppointmentStatusChange::creating(static fn () => throw new RuntimeException('Falha simulada na gravação do histórico.'));

        try {
            $this->inTenant(fn () => app(ChangeAppointmentStatus::class)->handle($appointment, AppointmentStatus::InProgress));
            self::fail('A alteração de estado foi concluída sem histórico.');
        } catch (RuntimeException $exception) {
            $this->assertSame('Falha simulada na gravação do histórico.', $exception->getMessage());
        } finally {
            AppointmentStatusChange::flushEventListeners();
        }

        $this->assertDatabaseHas('appointments', ['id' => $appointment->id, 'status' => AppointmentStatus::Scheduled->value]);
        $this->assertDatabaseEmpty('appointment_status_changes');
    }

    public function test_update_requires_a_manager_and_the_current_tenant(): void
    {
        $appointment = $this->appointment($this->tenant);
        $foreign = $this->appointment(Tenant::factory()->create());

        foreach ([[Role::Barber, $appointment], [Role::Manager, $foreign]] as [$role, $record]) {
            $this->signIn($role);
            try {
                $this->inTenant(fn () => app(ChangeAppointmentStatus::class)->handle($record, AppointmentStatus::InProgress));
                self::fail('A autorização aceitou a alteração.');
            } catch (AuthorizationException $exception) {
                $this->assertTrue($exception->toResponse()->denied());
            }
        }

        $this->assertDatabaseEmpty('appointment_status_changes');
    }

    public function test_database_rejects_a_history_entry_for_an_appointment_or_unit_from_another_tenant(): void
    {
        $actor = $this->signIn(Role::Manager);
        $appointment = $this->appointment($this->tenant);
        $foreign = $this->appointment(Tenant::factory()->create());
        $history = [
            'tenant_id' => $this->tenant->id,
            'appointment_id' => $appointment->id,
            'branch_id' => $appointment->branch_id,
            'actor_id' => $actor->id,
            'previous_status' => AppointmentStatus::Scheduled->value,
            'new_status' => AppointmentStatus::InProgress->value,
            'occurred_at' => '2026-12-07 13:00:00',
        ];

        foreach (['appointment_id' => $foreign->id, 'branch_id' => $foreign->branch_id] as $field => $value) {
            try {
                DB::transaction(fn () => DB::table('appointment_status_changes')->insert(array_replace($history, [$field => $value])));
                self::fail('O PostgreSQL aceitou uma referência de outra empresa.');
            } catch (QueryException $exception) {
                $this->assertSame('23503', $exception->getCode());
            }
        }

        $this->assertDatabaseEmpty('appointment_status_changes');
    }

    private function assertInvalid(Appointment $appointment, AppointmentStatus $target): void
    {
        try {
            app(ChangeAppointmentStatus::class)->handle($appointment, $target);
            self::fail('A transição deveria ter sido rejeitada.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('status', $exception->errors());
        }
    }

    private function appointment(Tenant $tenant, AppointmentStatus $status = AppointmentStatus::Scheduled): Appointment
    {
        return app(TenantContext::class)->run($tenant, function () use ($tenant, $status): Appointment {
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

            return Appointment::query()->create([
                'branch_id' => $branch->id,
                'customer_id' => $customer->id,
                'professional_id' => $professional->id,
                'service_id' => $service->id,
                'starts_at' => '2026-12-07 13:30:00',
                'ends_at' => '2026-12-07 14:00:00',
                'price' => $service->price,
                'currency' => $tenant->currency,
                'status' => $status,
            ]);
        });
    }

    private function signIn(Role $role): User
    {
        $user = User::factory()->forTenant($this->tenant)->create();
        $user->assignRole($role->value);
        $this->actingAs($user);

        return $user;
    }

    private function inTenant(\Closure $callback): mixed
    {
        return app(TenantContext::class)->run($this->tenant, $callback);
    }
}
