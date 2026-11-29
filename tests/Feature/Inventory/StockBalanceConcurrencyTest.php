<?php

namespace Tests\Feature\Inventory;

use App\Actions\StockMovements\RecordStockMovement;
use App\Enums\Permission as PermissionName;
use App\Models\Branch;
use App\Models\Product;
use App\Models\Tenant;
use App\Models\User;
use App\Services\Inventory\StockBalance;
use App\Support\Tenancy\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\Group;
use Spatie\Permission\Models\Permission;
use Symfony\Component\Process\Process;
use Tests\TestCase;

#[Group('concurrency')]
class StockBalanceConcurrencyTest extends TestCase
{
    use RefreshDatabase;

    public function test_concurrent_outbound_waits_and_rechecks_the_committed_balance(): void
    {
        $primary = DB::connection();
        self::assertSame('pgsql', $primary->getDriverName());
        self::assertMatchesRegularExpression('/\Abarber_manager_test(?:_test_[0-9]+)?\z/', $primary->getDatabaseName());

        config(['database.connections.stock_fixtures' => array_replace($primary->getConfig(), [
            'name' => 'stock_fixtures',
            'url' => null,
        ])]);
        $fixtures = DB::connection('stock_fixtures');
        DB::setDefaultConnection('stock_fixtures');

        $worker = $tenant = $actor = $permission = null;
        try {
            [$tenant, $actor, $permission, $movement] = $fixtures->transaction(function (): array {
                $tenant = Tenant::factory()->create();
                $actor = User::factory()->forTenant($tenant)->create();
                $permission = Permission::findOrCreate(PermissionName::StockManage->value, 'web');
                $actor->givePermissionTo($permission);
                $this->actingAs($actor);

                $movement = app(TenantContext::class)->run($tenant, function () use ($tenant): array {
                    $branch = Branch::factory()->for($tenant)->create(['is_active' => true]);
                    $product = Product::query()->create(['sku' => 'RACE', 'name' => 'Produto', 'price' => '10.00']);
                    $movement = [
                        'branch_id' => $branch->id,
                        'product_id' => $product->id,
                        'quantity' => 4,
                        'type' => 'outbound',
                        'occurred_on' => '2020-01-01',
                        'reason' => 'Movimentação concorrente',
                    ];
                    app(RecordStockMovement::class)->handle(['type' => 'inbound', 'quantity' => 5] + $movement, (string) Str::uuid());

                    return $movement;
                });

                return [$tenant, $actor, $permission, $movement];
            });

            $fixtures->beginTransaction();
            $winner = app(TenantContext::class)->run($tenant, fn () => app(RecordStockMovement::class)->handle($movement, (string) Str::uuid()));

            $worker = new Process(
                [PHP_BINARY, dirname(__DIR__, 2).'/Support/stock-balance-worker.php'],
                dirname(__DIR__, 3),
                ['APP_ENV' => 'testing'],
                json_encode(['connection' => $primary->getConfig(), 'job' => [
                    'actor_id' => $actor->id,
                    'tenant_id' => $tenant->id,
                    'movement' => $movement,
                    'request_id' => (string) Str::uuid(),
                ]], JSON_THROW_ON_ERROR)."\n",
                20,
            );
            $worker->start();
            $blocker = $fixtures->selectOne('SELECT pg_backend_pid() AS pid')->pid;
            $this->assertWorkerIsBlocked($worker, $blocker);
            $fixtures->commit();

            $this->assertSame(0, $worker->wait(), $worker->getErrorOutput());
            [, $result] = explode("\n", $worker->getOutput());
            $this->assertSame([
                'errors' => ['data.quantity' => ['Saldo insuficiente. Disponível nesta unidade: 1.']],
            ], json_decode($result, true, flags: JSON_THROW_ON_ERROR));

            $this->assertSame(2, $fixtures->table('stock_movements')->where('tenant_id', $tenant->id)->count());
            $this->assertSame(4, $fixtures->table('stock_movements')->where('id', $winner->id)->value('quantity'));
            $this->assertSame(1, app(TenantContext::class)->run($tenant, fn () => app(StockBalance::class)
                ->available($movement['branch_id'], $movement['product_id'])));
        } finally {
            try {
                if ($fixtures->transactionLevel() > 0) {
                    $fixtures->rollBack();
                }

                $worker?->stop(0.25);

                if ($tenant !== null) {
                    $fixtures->transaction(function () use ($fixtures, $tenant, $actor, $permission): void {
                        foreach (['stock_movements', 'branches', 'products'] as $table) {
                            $fixtures->table($table)->where('tenant_id', $tenant->id)->delete();
                        }

                        $fixtures->table('model_has_permissions')->where('model_type', $actor->getMorphClass())
                            ->where('model_id', $actor->id)->delete();
                        $fixtures->table('users')->where('id', $actor->id)->delete();
                        $fixtures->table('tenants')->where('id', $tenant->id)->delete();

                        if ($permission->wasRecentlyCreated) {
                            $permission->delete();
                        }
                    });
                }
            } finally {
                DB::setDefaultConnection($primary->getName());
                DB::purge('stock_fixtures');
            }
        }
    }

    private function assertWorkerIsBlocked(Process $worker, int $blocker): void
    {
        $deadline = hrtime(true) + 5_000_000_000;

        do {
            $running = $worker->isRunning();

            if (preg_match('/"pid":(\d+)\}\n/', $worker->getOutput(), $matches)
                && DB::selectOne('SELECT ?::integer = ANY(pg_blocking_pids(?::integer)) AS blocked', [$blocker, (int) $matches[1]])->blocked) {
                return;
            }

            usleep(10_000);
        } while ($running && hrtime(true) < $deadline);

        self::fail('O processo concorrente deveria aguardar a primeira saída. '.$worker->getErrorOutput());
    }
}
