<?php

namespace Devdojo\Billing\Tests;

use Devdojo\Billing\BillingServiceProvider;
use Devdojo\ConfigWriter\ServiceProvider as ConfigWriterServiceProvider;
use Laravel\Folio\FolioServiceProvider;
use Livewire\LivewireServiceProvider;
use Livewire\Volt\VoltServiceProvider;
use Orchestra\Testbench\TestCase as Orchestra;
use Spatie\Permission\PermissionServiceProvider;

class TestCase extends Orchestra
{
    protected function getPackageProviders($app): array
    {
        return [
            ConfigWriterServiceProvider::class,
            LivewireServiceProvider::class,
            VoltServiceProvider::class,
            FolioServiceProvider::class,
            PermissionServiceProvider::class,
            BillingServiceProvider::class,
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

        // Point the package at the test User model.
        $app['config']->set('auth.providers.users.model', \Devdojo\Billing\Tests\Models\User::class);
        $app['config']->set('devdojo.billing.settings.user_model', \Devdojo\Billing\Tests\Models\User::class);
    }

    protected function defineDatabaseMigrations(): void
    {
        $paths = [
            // Host users + api_keys + Spatie permission tables (test stubs).
            __DIR__.'/database/migrations',
            // Package billing migrations.
            __DIR__.'/../database/migrations',
        ];

        foreach (array_filter($paths, 'is_dir') as $path) {
            $this->loadMigrationsFrom($path);
        }
    }
}
