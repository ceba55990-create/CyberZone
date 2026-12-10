<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\DB;
use LogicException;
use Spatie\Permission\PermissionRegistrar;

abstract class TestCase extends BaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();

        config([
            'permission.cache.store' => 'array',
            'database.default' => 'sqlite',
            'database.connections.sqlite.database' => ':memory:',
            'database.connections.sqlite.url' => null,
        ]);
        DB::purge('sqlite');

        $connection = DB::connection();

        if ($connection->getDriverName() !== 'sqlite' || $connection->getDatabaseName() !== ':memory:') {
            throw new LogicException('Feature tests require an isolated SQLite in-memory database.');
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();

        foreach ([
            '0001_01_01_000000_create_users_table.php',
            '2026_12_10_040518_create_permission_tables.php',
            '2026_11_09_010803_create_country_table.php',
            '2026_11_09_042646_create_computers_table.php',
            '2026_11_22_000000_create_tracker_table.php',
            '2026_11_22_000001_add_status_filter_to_tracker_table.php',
        ] as $migrationFile) {
            $migration = require database_path('migrations/'.$migrationFile);
            $migration->up();
        }
    }

    protected function tearDown(): void
    {
        try {
            app(PermissionRegistrar::class)->forgetCachedPermissions();
        } finally {
            parent::tearDown();
        }
    }
}
