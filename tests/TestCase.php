<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use RuntimeException;

abstract class TestCase extends BaseTestCase
{
    protected function setUpTraits(): array
    {
        // Check the resolved configuration before RefreshDatabase can run migrations.
        $connection = DB::connection();

        if (! $this->app->environment('testing') || $connection->getDriverName() !== 'pgsql'
            || ! preg_match('/\Abarber_manager_test(?:_test_[0-9]+)?\z/', $connection->getDatabaseName())) {
            throw new RuntimeException('A suíte requer PostgreSQL no banco barber_manager_test ou em um banco de testes paralelo.');
        }

        return parent::setUpTraits();
    }

    protected function tearDown(): void
    {
        // Livewire only clears its static caches inside Livewire::test(). The panel tests
        // render real HTTP requests, so without this the caches keep each test's container alive.
        if ($this->app !== null) {
            Livewire::flushState();
        }

        parent::tearDown();
    }
}
