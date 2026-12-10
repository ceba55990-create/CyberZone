<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\RbacSeeder;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\BreezeTestCase;

class RbacTest extends BreezeTestCase
{
    public function test_seeder_creates_roles_and_permissions_for_web_guard(): void
    {
        $this->seed(RbacSeeder::class);

        $this->assertSame(['admin', 'author'], Role::orderBy('name')->pluck('name')->all());
        $this->assertSame(['createPost', 'updateOwnPost', 'updatePost'], Permission::orderBy('name')->pluck('name')->all());
        $this->assertSame(['web'], Role::distinct()->pluck('guard_name')->all());
        $this->assertSame(['web'], Permission::distinct()->pluck('guard_name')->all());
    }

    public function test_author_has_only_create_and_update_own_permissions(): void
    {
        $this->seed(RbacSeeder::class);

        $this->assertSame(['createPost', 'updateOwnPost'], Role::findByName('author', 'web')->permissions->pluck('name')->sort()->values()->all());
    }

    public function test_admin_has_all_three_permissions(): void
    {
        $this->seed(RbacSeeder::class);

        $this->assertSame(['createPost', 'updateOwnPost', 'updatePost'], Role::findByName('admin', 'web')->permissions->pluck('name')->sort()->values()->all());
    }

    public function test_repeated_seeding_restores_permissions_without_duplicates_or_assigning_users(): void
    {
        $user = User::factory()->create();
        $this->seed(RbacSeeder::class);
        $roleIds = Role::orderBy('id')->pluck('id')->all();
        $permissionIds = Permission::orderBy('id')->pluck('id')->all();
        Role::findByName('author', 'web')->givePermissionTo('updatePost');
        Role::findByName('admin', 'web')->revokePermissionTo('createPost');

        $this->seed(RbacSeeder::class);

        $this->assertSame($roleIds, Role::orderBy('id')->pluck('id')->all());
        $this->assertSame($permissionIds, Permission::orderBy('id')->pluck('id')->all());
        $this->assertDatabaseCount('role_has_permissions', 5);
        $this->assertFalse(Role::findByName('author', 'web')->hasPermissionTo('updatePost'));
        $this->assertTrue(Role::findByName('admin', 'web')->hasPermissionTo('createPost'));
        $this->assertFalse($user->fresh()->hasAnyRole(['author', 'admin']));
        $this->assertDatabaseCount('model_has_roles', 0);
    }

    public function test_user_can_be_assigned_and_reassigned_roles_with_effective_permissions(): void
    {
        $this->seed(RbacSeeder::class);
        $user = User::factory()->create();

        $user->syncRoles('author');
        $this->assertTrue($user->hasRole('author', 'web'));
        $this->assertTrue($user->can('createPost'));
        $this->assertTrue($user->can('updateOwnPost'));
        $this->assertFalse($user->can('updatePost'));

        $user->syncRoles('admin');
        $this->assertFalse($user->hasRole('author', 'web'));
        $this->assertTrue($user->hasRole('admin', 'web'));
        $this->assertTrue($user->can('updatePost'));
        $this->assertDatabaseCount('model_has_roles', 1);
    }

    public function test_directory_displays_roles_and_missing_roles_with_eager_loading(): void
    {
        $this->seed(RbacSeeder::class);
        $member = User::factory()->create(['name' => 'A No role']);
        $author = User::factory()->create(['name' => 'B Author']);
        $author->syncRoles('author');
        $admin = User::factory()->create(['name' => 'C Admin']);
        $admin->syncRoles(['author', 'admin']);
        $unsafeRole = Role::findOrCreate('<script>alert("role")</script>', 'web');
        $admin->assignRole($unsafeRole);

        $this->actingAs($admin);
        // Warm the shared menu's authorization, then measure directory eager loading.
        $this->get('/')->assertOk();
        DB::enableQueryLog();
        $response = $this->get('/users')->assertOk()->assertSee('Ролі')
            ->assertSeeInOrder(['A No role', '—', 'B Author', 'author', 'C Admin', 'admin'])
            ->assertSee($unsafeRole->name)->assertDontSee($unsafeRole->name, false);
        $queries = collect(DB::getQueryLog());
        DB::disableQueryLog();

        $users = $response->viewData('users');
        $this->assertSame(15, $users->perPage());
        $this->assertTrue($users->every(fn (User $user) => $user->relationLoaded('roles')));
        $this->assertSame(1, $queries->filter(fn (array $query) => str_contains($query['query'], '"model_has_roles"'))->count());
        $this->assertSame(['id', 'name', 'created_at'], array_keys($users->first()->getAttributes()));
    }
}
