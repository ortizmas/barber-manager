<?php

use App\Actions\StockMovements\RecordStockMovement;
use App\Models\Tenant;
use App\Models\User;
use App\Support\Tenancy\TenantContext;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

require dirname(__DIR__, 2).'/vendor/autoload.php';

['connection' => $configuration, 'job' => $job] = json_decode((string) fgets(STDIN), true, flags: JSON_THROW_ON_ERROR);
$app = require dirname(__DIR__, 2).'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

if (! $app->environment('testing') || $configuration['driver'] !== 'pgsql'
    || ! preg_match('/\Abarber_manager_test(?:_test_[0-9]+)?\z/', $configuration['database'])) {
    throw new RuntimeException('The worker requires the dedicated PostgreSQL test database.');
}

config([
    'database.default' => 'stock_worker',
    'database.connections.stock_worker' => array_replace($configuration, ['name' => 'stock_worker', 'url' => null]),
    'cache.default' => 'array',
]);

if (DB::selectOne('SELECT current_database() AS name')->name !== $configuration['database']) {
    throw new RuntimeException('The connected database does not match the expected test database.');
}

DB::statement("SET statement_timeout = '12s'");
auth()->setUser(User::query()->findOrFail($job['actor_id']));
$tenant = Tenant::query()->findOrFail($job['tenant_id']);

echo json_encode(['pid' => DB::selectOne('SELECT pg_backend_pid() AS pid')->pid], JSON_THROW_ON_ERROR)."\n";
flush();

try {
    $movement = app(TenantContext::class)->run($tenant, fn () => app(RecordStockMovement::class)->handle($job['movement'], $job['request_id']));
    echo json_encode(['saved' => $movement->id], JSON_THROW_ON_ERROR)."\n";
} catch (ValidationException $exception) {
    echo json_encode(['errors' => $exception->errors()], JSON_THROW_ON_ERROR)."\n";
}
