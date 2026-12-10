<?php

namespace Tests;

use Database\Seeders\RbacSeeder;

abstract class BlogAdminTestCase extends AuthenticatedTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RbacSeeder::class);
        auth()->user()->assignRole('admin');
    }
}
