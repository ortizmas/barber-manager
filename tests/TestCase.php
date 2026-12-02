<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\DB;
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
}
