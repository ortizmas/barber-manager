<?php

namespace Tests\Feature\Appointments;

use App\Enums\AppointmentStatus;
use App\Enums\Permission as PermissionName;
use App\Models\Branch;
use App\Models\Customer;
use App\Models\Professional;
use App\Models\Service;
use App\Models\ServiceCategory;
use App\Models\Tenant;
use App\Models\User;
use App\Models\WorkSchedule;
use App\Support\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Database\Connection;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\Group;
use Spatie\Permission\Models\Permission;
use Tests\Support\AppointmentRaceProcess;
use Tests\TestCase;

#[Group('concurrency')]
class AppointmentConcurrencyTest extends TestCase
{
    use RefreshDatabase;

    private const NOW = '2026-12-07 12:00:00 UTC';

    private ?Connection $fixtures = null;

    private array $workers = [];

    private array $tenantIds = [];

    private array $permissionIds = [];

    protected function setUp(): void
    {
        parent::setUp();

        $connection = DB::connection();
        self::assertSame('pgsql', $connection->getDriverName());
        self::assertMatchesRegularExpression('/\Abarber_manager_test(?:_test_[0-9]+)?\z/', $connection->getDatabaseName());

        config(['database.connections.race_fixtures' => array_replace($connection->getConfig(), [
            'name' => 'race_fixtures',
            'url' => null,
        ])]);
        $this->fixtures = DB::connection('race_fixtures');
    }

    protected function tearDown(): void
    {
        try {
            foreach ($this->workers as $worker) {
                $worker->stop();
            }

            if ($this->fixtures !== null) {
                $this->fixtures->transaction(function (): void {
                    foreach ([
                        'appointment_status_changes', 'appointment_reschedules', 'appointments', 'work_schedules',
                        'services', 'service_categories', 'professionals', 'customers', 'branches',
                    ] as $table) {
                        $this->fixtures->table($table)->whereIn('tenant_id', $this->tenantIds)->delete();
                    }

                    $actorIds = $this->fixtures->table('users')->whereIn('tenant_id', $this->tenantIds)->pluck('id');
                    $this->fixtures->table('model_has_permissions')
                        ->where('model_type', (new User)->getMorphClass())->whereIn('model_id', $actorIds)->delete();
                    $this->fixtures->table('users')->whereIn('id', $actorIds)->delete();
                    $this->fixtures->table('tenants')->whereIn('id', $this->tenantIds)->delete();
                    $this->fixtures->table('permissions')->whereIn('id', $this->permissionIds)->delete();
                });

                DB::purge('race_fixtures');
            }
        } finally {
            parent::tearDown();
        }
    }

    public function test_admin_booking_wins_over_a_public_booking_without_leaving_an_orphan_customer(): void
    {
        $data = $this->fixture();
        [$admin, $adminPid] = $this->worker('admin-book', $data, ['pause_before_write' => true]);
        [$public, $publicPid] = $this->worker('public-book', $data, ['actor_id' => null, 'pause_before_write' => true]);

        $admin->send('run');
        $public->send('run');
        $admin->receive('ready');
        $public->receive('ready');

        $admin->send('write');
        $saved = $admin->receive('saved');

        $public->send('write');
        $this->assertWaitingFor($public, $publicPid, $adminPid);
        $this->commit($admin);

        $this->assertSame(['starts_at'], $public->receive('rejected')['fields']);
        $this->assertDatabaseHas('appointments', [
            'id' => $saved['appointment_id'],
            'customer_id' => $data['customer_id'],
            'starts_at' => '2026-12-07 13:00:00',
        ]);
        $this->assertSame(1, DB::table('appointments')->where('tenant_id', $data['tenant_id'])->count());
        $this->assertSame(1, DB::table('customers')->where('tenant_id', $data['tenant_id'])->count());
    }

    public function test_competing_reschedules_keep_the_losing_reservation_and_its_history_intact(): void
    {
        $data = $this->fixture();
        $firstId = $this->appointment($data, '13:00');
        $secondId = $this->appointment($data, '13:30');
        $target = ['starts_at' => '2026-12-07 14:30:00 UTC', 'pause_before_write' => true];
        [$first, $firstPid] = $this->worker('reschedule', $data, ['appointment_id' => $firstId] + $target);
        [$second, $secondPid] = $this->worker('reschedule', $data, ['appointment_id' => $secondId] + $target);

        $first->send('run');
        $second->send('run');
        $first->receive('ready');
        $second->receive('ready');

        $first->send('write');
        $first->receive('saved');
        $second->send('write');
        $this->assertWaitingFor($second, $secondPid, $firstPid);
        $this->commit($first);

        $this->assertSame(['starts_at'], $second->receive('rejected')['fields']);
        $this->assertDatabaseHas('appointments', [
            'id' => $firstId, 'starts_at' => '2026-12-07 14:30:00', 'ends_at' => '2026-12-07 15:00:00',
        ]);
        $this->assertDatabaseHas('appointments', [
            'id' => $secondId, 'starts_at' => '2026-12-07 13:30:00', 'ends_at' => '2026-12-07 14:00:00',
        ]);
        $this->assertDatabaseHas('appointment_reschedules', ['appointment_id' => $firstId, 'previous_starts_at' => '2026-12-07 13:00:00']);
        $this->assertDatabaseMissing('appointment_reschedules', ['appointment_id' => $secondId]);
    }

    public function test_two_concurrent_confirmations_create_only_one_status_change(): void
    {
        $data = $this->fixture();
        $token = Str::random(48);
        $appointmentId = $this->appointment($data, '13:00', $token);
        $arguments = ['appointment_id' => $appointmentId, 'token' => $token, 'actor_id' => null];
        [$first, $firstPid] = $this->worker('confirm', $data, $arguments);
        [$second, $secondPid] = $this->worker('confirm', $data, $arguments);

        $first->send('run');
        $first->receive('saved');
        $second->send('run');
        $this->assertWaitingFor($second, $secondPid, $firstPid);
        $this->commit($first);

        $this->assertSame($appointmentId, $second->receive('saved')['appointment_id']);
        $this->commit($second);
        $this->assertDatabaseHas('appointments', ['id' => $appointmentId, 'status' => AppointmentStatus::Confirmed->value]);
        $this->assertSame(1, DB::table('appointment_status_changes')->where('appointment_id', $appointmentId)->count());
        $this->assertDatabaseHas('appointment_status_changes', [
            'appointment_id' => $appointmentId, 'actor_id' => null, 'new_status' => AppointmentStatus::Confirmed->value,
        ]);
    }

    public function test_confirmation_rechecks_the_status_after_a_concurrent_cancellation(): void
    {
        $data = $this->fixture();
        $token = Str::random(48);
        $appointmentId = $this->appointment($data, '13:00', $token);
        [$cancellation, $cancellationPid] = $this->worker('cancel', $data, ['appointment_id' => $appointmentId]);
        [$confirmation, $confirmationPid] = $this->worker('confirm', $data, [
            'appointment_id' => $appointmentId, 'token' => $token, 'actor_id' => null,
        ]);

        $cancellation->send('run');
        $cancellation->receive('saved');
        $confirmation->send('run');
        $this->assertWaitingFor($confirmation, $confirmationPid, $cancellationPid);
        $this->commit($cancellation);

        $this->assertSame(404, $confirmation->receive('rejected')['status']);
        $this->assertDatabaseHas('appointments', ['id' => $appointmentId, 'status' => AppointmentStatus::Canceled->value]);
        $this->assertSame(1, DB::table('appointment_status_changes')->where('appointment_id', $appointmentId)->count());
        $this->assertDatabaseHas('appointment_status_changes', [
            'appointment_id' => $appointmentId, 'actor_id' => $data['actor_id'], 'new_status' => AppointmentStatus::Canceled->value,
        ]);
    }

    public function test_a_confirmation_that_wins_the_lock_preserves_the_reservation_and_blocks_rebooking(): void
    {
        $data = $this->fixture();
        $token = Str::random(48);
        $appointmentId = $this->appointment($data, '13:00', $token, self::NOW);
        [$confirmation, $confirmationPid] = $this->worker('confirm', $data, [
            'appointment_id' => $appointmentId,
            'token' => $token,
            'actor_id' => null,
            'now' => '2026-12-07 11:59:59 UTC',
        ]);
        [$booking, $bookingPid] = $this->worker('public-book', $data, ['actor_id' => null]);

        $confirmation->send('run');
        $confirmation->receive('saved');
        $booking->send('run');
        $this->assertWaitingFor($booking, $bookingPid, $confirmationPid);
        $this->commit($confirmation);

        $this->assertSame(['starts_at'], $booking->receive('rejected')['fields']);
        $this->assertDatabaseHas('appointments', ['id' => $appointmentId, 'status' => AppointmentStatus::Confirmed->value]);
        $this->assertDatabaseMissing('appointment_status_changes', [
            'appointment_id' => $appointmentId, 'new_status' => AppointmentStatus::Expired->value,
        ]);
    }

    public function test_rebooking_expires_the_old_reservation_and_a_waiting_confirmation_is_rejected(): void
    {
        $data = $this->fixture();
        $foreign = $this->fixture();
        $token = Str::random(48);
        $appointmentId = $this->appointment($data, '13:00', $token, self::NOW);
        $foreignId = $this->appointment($foreign, '13:00', null, self::NOW);
        [$booking, $bookingPid] = $this->worker('public-book', $data, ['actor_id' => null]);
        [$confirmation, $confirmationPid] = $this->worker('confirm', $data, [
            'appointment_id' => $appointmentId,
            'token' => $token,
            'actor_id' => null,
            'now' => '2026-12-07 11:59:59 UTC',
        ]);

        $booking->send('run');
        $replacementId = $booking->receive('saved')['appointment_id'];
        $confirmation->send('run');
        $this->assertWaitingFor($confirmation, $confirmationPid, $bookingPid);
        $this->commit($booking);

        $this->assertSame(404, $confirmation->receive('rejected')['status']);
        $this->assertDatabaseHas('appointments', ['id' => $replacementId, 'status' => AppointmentStatus::Scheduled->value]);
        $this->assertDatabaseHas('appointments', [
            'id' => $appointmentId, 'status' => AppointmentStatus::Expired->value, 'confirmation_token_hash' => null,
        ]);
        $this->assertDatabaseHas('appointments', ['id' => $foreignId, 'status' => AppointmentStatus::Scheduled->value]);
        $this->assertSame(1, DB::table('appointment_status_changes')->where('appointment_id', $appointmentId)->count());
        $this->assertDatabaseHas('appointment_status_changes', [
            'appointment_id' => $appointmentId, 'actor_id' => null, 'new_status' => AppointmentStatus::Expired->value,
        ]);
    }

    public function test_independent_tenants_can_book_the_same_time_before_either_transaction_commits(): void
    {
        $local = $this->fixture();
        $other = $this->fixture();
        [$first] = $this->worker('admin-book', $local);
        [$second] = $this->worker('admin-book', $other);

        $first->send('run');
        $firstId = $first->receive('saved')['appointment_id'];
        $second->send('run');
        $secondId = $second->receive('saved')['appointment_id'];

        $this->commit($second);
        $this->commit($first);

        $this->assertDatabaseHas('appointments', ['id' => $firstId, 'tenant_id' => $local['tenant_id']]);
        $this->assertDatabaseHas('appointments', ['id' => $secondId, 'tenant_id' => $other['tenant_id']]);
    }

    private function worker(string $operation, array $data, array $overrides = []): array
    {
        $process = new AppointmentRaceProcess(DB::connection()->getConfig(), $overrides + $data + [
            'operation' => $operation,
            'now' => self::NOW,
            'starts_at' => '2026-12-07 13:00:00 UTC',
        ]);
        $this->workers[] = $process;

        return [$process, $process->receive('connected')['pid']];
    }

    private function commit(AppointmentRaceProcess $worker): void
    {
        $worker->send('commit');
        $worker->receive('committed');
    }

    private function assertWaitingFor(AppointmentRaceProcess $worker, int $waitingPid, int $blockingPid): void
    {
        $deadline = hrtime(true) + 5_000_000_000;

        do {
            if (! $worker->poll()) {
                self::fail('O processo concorrente terminou antes de aguardar a primeira transação.');
            }

            $waiting = DB::selectOne('SELECT ?::integer = ANY (pg_blocking_pids(?::integer)) AS waiting', [$blockingPid, $waitingPid]);

            if ($waiting->waiting) {
                return;
            }

            usleep(10_000);
        } while (hrtime(true) < $deadline);

        self::fail("O backend PostgreSQL {$waitingPid} não aguardou o backend {$blockingPid}.");
    }

    private function appointment(array $data, string $time, ?string $token = null, ?string $dueAt = null): int
    {
        $start = CarbonImmutable::parse('2026-12-07 '.$time.' UTC');

        return $this->fixtures->table('appointments')->insertGetId([
            'tenant_id' => $data['tenant_id'],
            'branch_id' => $data['branch_id'],
            'professional_id' => $data['professional_id'],
            'customer_id' => $data['customer_id'],
            'service_id' => $data['service_id'],
            'starts_at' => $start->toDateTimeString(),
            'ends_at' => $start->addMinutes(30)->toDateTimeString(),
            'price' => '45.00',
            'currency' => 'BRL',
            'public_booking_confirmation_due_at' => $dueAt === null ? null : CarbonImmutable::parse($dueAt)->utc()->toDateTimeString(),
            'confirmation_token_hash' => $token === null ? null : hash('sha256', $token),
            'confirmation_expires_at' => $token === null ? null : $start->toDateTimeString(),
        ]);
    }

    private function fixture(): array
    {
        $data = DB::usingConnection('race_fixtures', fn (): array => $this->fixtures->transaction(function (): array {
            $tenant = Tenant::factory()->create(['timezone' => 'UTC', 'currency' => 'BRL', 'public_booking_enabled' => true]);

            return app(TenantContext::class)->run($tenant, function () use ($tenant): array {
                $actor = User::factory()->forTenant($tenant)->create();

                foreach ([PermissionName::AppointmentsManage, PermissionName::SchedulesView] as $name) {
                    $permission = Permission::query()->firstOrCreate(['name' => $name->value, 'guard_name' => 'web']);
                    $actor->givePermissionTo($permission);

                    if ($permission->wasRecentlyCreated) {
                        $this->permissionIds[] = $permission->id;
                    }
                }

                $branch = Branch::factory()->for($tenant)->create(['is_active' => true]);
                $customer = Customer::query()->create(['name' => 'Cliente']);
                $professional = Professional::query()->create(['name' => 'Profissional']);
                $category = ServiceCategory::query()->create(['name' => 'Categoria']);
                $service = Service::query()->create([
                    'service_category_id' => $category->id,
                    'name' => 'Corte',
                    'price' => '45.00',
                    'duration_minutes' => 30,
                ]);
                $professional->services()->attach($service->id, ['tenant_id' => $tenant->id]);
                WorkSchedule::query()->create([
                    'branch_id' => $branch->id,
                    'professional_id' => $professional->id,
                    'weekday' => 1,
                    'starts_at' => '13:00',
                    'ends_at' => '16:00',
                ]);

                return [
                    'tenant_id' => $tenant->id,
                    'actor_id' => $actor->id,
                    'branch_id' => $branch->id,
                    'customer_id' => $customer->id,
                    'professional_id' => $professional->id,
                    'service_id' => $service->id,
                ];
            });
        }));

        $this->tenantIds[] = $data['tenant_id'];

        return $data;
    }
}
