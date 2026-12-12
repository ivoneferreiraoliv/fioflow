<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    public function createApplication()
    {
        $app = parent::createApplication();
        $connection = $app->make('db')->connection();
        if ($connection->getDriverName() !== 'pgsql' || $connection->getDatabaseName() !== 'fioflow_testing'
            || $connection->selectOne('select current_database() as name')->name !== 'fioflow_testing') {
            throw new \RuntimeException('Execute os testes apenas no PostgreSQL fioflow_testing.');
        }

        return $app;
    }
}
