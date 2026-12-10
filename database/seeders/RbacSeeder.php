<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

class RbacSeeder extends Seeder
{
    public function run(): void
    {
        $registrar = app(PermissionRegistrar::class);
        $registrar->forgetCachedPermissions();

        $permissions = collect(['createPost', 'updateOwnPost', 'updatePost'])
            ->map(fn (string $name) => Permission::findOrCreate($name, 'web'));

        Role::findOrCreate('author', 'web')->syncPermissions($permissions->take(2));
        Role::findOrCreate('admin', 'web')->syncPermissions($permissions);

        $registrar->forgetCachedPermissions();
    }
}
