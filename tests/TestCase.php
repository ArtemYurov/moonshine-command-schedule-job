<?php

namespace ArtemYurov\CommandScheduleJob\Tests;

use ArtemYurov\CommandScheduleJob\Providers\CommandScheduleJobServiceProvider;
use Orchestra\Testbench\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    protected function getPackageProviders($app): array
    {
        return [
            CommandScheduleJobServiceProvider::class,
        ];
    }

    protected function defineEnvironment($app): void
    {
        $app['config']->set('database.default', 'testing');
        $app['config']->set('database.connections.testing', [
            'driver' => 'sqlite',
            'database' => ':memory:',
            'prefix' => '',
        ]);

        // Tests run in APP_ENV=testing: register in every environment unless a test narrows it.
        $app['config']->set('command-schedule-job.schedule_environments', []);
        $app['config']->set('command-schedule.discovery.paths', []);
        $app['config']->set('command-schedule.discovery.namespaces', []);
    }

    protected function defineDatabaseMigrations(): void
    {
        $this->loadMigrationsFrom(__DIR__ . '/../database/migrations');
    }
}
