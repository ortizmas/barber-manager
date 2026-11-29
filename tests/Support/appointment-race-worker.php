<?php

use App\Actions\Appointments\BookAppointment;
use App\Actions\Appointments\BookPublicAppointment;
use App\Actions\Appointments\ChangeAppointmentStatus;
use App\Actions\Appointments\RescheduleAppointment;
use App\Models\Appointment;
use App\Models\Tenant;
use App\Models\User;
use App\Support\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

require dirname(__DIR__, 2).'/vendor/autoload.php';

$send = static function (string $event, array $data = []): void {
    fwrite(STDOUT, json_encode(['event' => $event] + $data, JSON_THROW_ON_ERROR)."\n");
    fflush(STDOUT);
};

$await = static function (string $command): void {
    if (trim((string) fgets(STDIN)) !== $command) {
        throw new RuntimeException("Expected worker command {$command}.");
    }
};

try {
    ['connection' => $configuration, 'job' => $job] = json_decode((string) fgets(STDIN), true, flags: JSON_THROW_ON_ERROR);

    $app = require dirname(__DIR__, 2).'/bootstrap/app.php';
    $app->make(Kernel::class)->bootstrap();

    if (! $app->environment('testing') || $configuration['driver'] !== 'pgsql'
        || ! preg_match('/\Abarber_manager_test(?:_test_[0-9]+)?\z/', $configuration['database'])) {
        throw new RuntimeException('The worker requires the dedicated PostgreSQL test database.');
    }

    config([
        'database.default' => 'appointment_worker',
        'database.connections.appointment_worker' => array_replace($configuration, ['name' => 'appointment_worker', 'url' => null]),
        'cache.default' => 'array',
        'session.driver' => 'array',
    ]);

    CarbonImmutable::setTestNow(CarbonImmutable::parse($job['now']));
    $connection = DB::connection();

    if ($connection->selectOne('SELECT current_database() AS name')->name !== $configuration['database']) {
        throw new RuntimeException('The connected database does not match the expected test database.');
    }

    $connection->statement("SET statement_timeout = '12s'");
    $pid = $connection->selectOne('SELECT pg_backend_pid() AS pid')->pid;

    if (isset($job['actor_id'])) {
        auth()->setUser(User::query()->findOrFail($job['actor_id']));
    }

    if ($job['pause_before_write'] ?? false) {
        $pause = static function () use ($send, $await): void {
            $send('ready');
            $await('write');
        };

        match ($job['operation']) {
            'admin-book', 'public-book' => Appointment::creating($pause),
            'reschedule' => Appointment::updating($pause),
        };
    }

    $tenant = Tenant::query()->findOrFail($job['tenant_id']);
    $send('connected', ['pid' => $pid]);
    $await('run');

    $connection->beginTransaction();
    try {
        $appointment = app(TenantContext::class)->run($tenant, static function () use ($job): Appointment {
            return match ($job['operation']) {
                'admin-book' => app(BookAppointment::class)->handle(
                    $job['branch_id'],
                    $job['customer_id'],
                    $job['professional_id'],
                    $job['service_id'],
                    CarbonImmutable::parse($job['starts_at']),
                ),
                'public-book' => app(BookPublicAppointment::class)->handle(
                    $job['branch_id'],
                    $job['professional_id'],
                    $job['service_id'],
                    CarbonImmutable::parse($job['starts_at']),
                    'Visitante',
                    '11988880000',
                ),
                'reschedule' => app(RescheduleAppointment::class)->handle(
                    Appointment::query()->findOrFail($job['appointment_id']),
                    $job['branch_id'],
                    $job['professional_id'],
                    CarbonImmutable::parse($job['starts_at']),
                ),
                'cancel' => app(ChangeAppointmentStatus::class)->cancel(
                    Appointment::query()->findOrFail($job['appointment_id']),
                    'Cancelamento solicitado',
                ),
                'confirm' => app(ChangeAppointmentStatus::class)->confirmWithToken($job['appointment_id'], $job['token']),
            };
        });

        $send('saved', ['appointment_id' => $appointment->id]);
        $await('commit');
        $connection->commit();
        $send('committed');
    } catch (ValidationException $exception) {
        $connection->rollBack(0);
        $send('rejected', ['fields' => array_keys($exception->errors())]);
    } catch (HttpExceptionInterface $exception) {
        $connection->rollBack(0);
        $send('rejected', ['status' => $exception->getStatusCode()]);
    }
} catch (Throwable $exception) {
    fwrite(STDERR, $exception::class.($exception instanceof QueryException ? ' SQLSTATE '.$exception->getCode() : ''));
    exit(1);
}
