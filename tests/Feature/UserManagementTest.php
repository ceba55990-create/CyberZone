<?php

namespace Tests\Feature;

use App\Models\Blog;
use App\Models\Filter;
use App\Models\User;
use Database\Seeders\RbacSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\DataProvider;
use Spatie\Permission\Models\Role;
use Tests\BreezeTestCase;

class UserManagementTest extends BreezeTestCase
{
    private User $admin;

    private User $author;

    private User $member;

    private User $target;

    private Blog $news;

    private Filter $tag;

    protected function setUp(): void
    {
        parent::setUp();
        $this->createNewsTables();
        Schema::enableForeignKeyConstraints();
        $this->seed(RbacSeeder::class);
        $this->admin = User::factory()->create(['name' => 'Managing admin', 'email' => 'admin.case5@example.test']);
        $this->admin->assignRole('admin');
        $this->author = User::factory()->create();
        $this->author->assignRole('author');
        $this->member = User::factory()->create();
        $this->target = User::factory()->create(['name' => 'Target author']);
        $this->target->assignRole('author');
        $this->news = Blog::create(['title' => 'Retained news', 'user_id' => $this->target->id]);
        $this->news->translations()->create(['locale' => 'en', 'title' => 'Retained translation']);
        $this->tag = Filter::create(['filter_name' => 'Retained tag']);
        $this->news->filters()->attach($this->tag);
    }

    public static function deniedActors(): array
    {
        return [['guest'], ['author'], ['member']];
    }

    #[DataProvider('deniedActors')]
    public function test_guests_and_non_admins_cannot_access_any_user_management_operation(string $actor): void
    {
        if ($actor !== 'guest') {
            $this->actingAs($this->{$actor});
        }
        $before = $this->snapshot();
        foreach ([
            ['get', route('users.index')], ['get', route('users.edit', $this->target)],
            ['put', route('users.update', $this->target)], ['delete', route('users.destroy', $this->target)],
        ] as [$method, $url]) {
            $response = $this->{$method}($url, $this->validData());
            $actor === 'guest' ? $response->assertRedirectToRoute('login') : $response->assertForbidden();
            $this->assertSame($before, $this->snapshot());
        }
    }

    public function test_admin_sees_edit_form_current_roles_and_policy_controlled_actions(): void
    {
        $this->actingAs($this->admin);
        $response = $this->get(route('users.index'))->assertOk()->assertSee('Дії');
        $this->assertSame(15, $response->viewData('users')->perPage());
        foreach ([$this->admin, $this->author, $this->member, $this->target] as $user) {
            $response->assertSee('href="'.route('users.edit', $user).'"', false);
            if ($user->is($this->admin)) {
                $response->assertDontSee('action="'.route('users.destroy', $user).'"', false);
            } else {
                $response->assertSee('action="'.route('users.destroy', $user).'"', false);
            }
        }
        $response->assertSee('name="_method" value="DELETE"', false)
            ->assertSee('name="_token"', false)->assertSee('onsubmit="return confirm(', false);
        $edit = $this->get(route('users.edit', $this->target))->assertOk()->assertViewIs('users.edit')
            ->assertSee('value="'.$this->target->email.'"', false)->assertSee('Поточні ролі: author')
            ->assertSee('name="roles[]"', false)->assertSee('name="_method" value="PUT"', false);
        $this->assertSame(['author'], $edit->viewData('assignedRoles'));
        $this->assertSame(['admin', 'author'], $edit->viewData('roles')->pluck('name')->all());
        $this->assertTrue($edit->viewData('roles')->every(fn ($role) => $role->guard_name === 'web'));
        $this->assertTrue(Gate::forUser($this->admin)->allows('update', $this->admin));
        $this->assertFalse(Gate::forUser($this->admin)->allows('delete', $this->admin));
        $this->assertFalse(Gate::forUser($this->author)->allows('update', $this->target));
        $this->assertFalse(Gate::forUser($this->author)->allows('delete', $this->target));
    }

    public function test_admin_updates_another_users_data_and_roles_and_effective_access_changes(): void
    {
        $this->actingAs($this->admin)->put(route('users.update', $this->target), $this->validData())
            ->assertRedirectToRoute('users.index')->assertSessionHasNoErrors()->assertSessionHas('success');
        $target = $this->target->fresh();
        $this->assertSame('Updated target', $target->name);
        $this->assertSame('updated.case5@example.test', $target->email);
        $this->assertNull($target->email_verified_at);
        $this->assertSame(['admin'], $target->getRoleNames()->all());
        $this->actingAs($target)->get(route('stats.pages'))->assertOk();

        // No checked roles in the HTML form means roles is omitted, not null.
        $data = ['name' => $target->name, 'email' => $target->email];
        $this->actingAs($this->admin)->put(route('users.update', $target), $data)
            ->assertRedirectToRoute('users.index')->assertSessionHasNoErrors();
        $this->assertCount(0, $target->fresh()->roles);
        $this->actingAs($target->fresh())->get(route('stats.pages'))->assertForbidden();
        $this->get(route('dashboard'))->assertForbidden();
    }

    public function test_self_edit_keeps_admin_and_unchanged_email_keeps_verification(): void
    {
        $verified = $this->admin->email_verified_at->toISOString();
        $this->actingAs($this->admin)->get(route('users.edit', $this->admin))->assertOk();
        $this->put(route('users.update', $this->admin), [
            'name' => 'Renamed admin', 'email' => $this->admin->email, 'roles' => ['author', 'admin'],
        ])->assertRedirectToRoute('users.index')->assertSessionHasNoErrors();
        $admin = $this->admin->fresh();
        $this->assertSame('Renamed admin', $admin->name);
        $this->assertSame($verified, $admin->email_verified_at->toISOString());
        $this->assertTrue($admin->hasAllRoles(['author', 'admin']));
    }

    public function test_invalid_names_emails_and_roles_are_rejected_without_partial_updates(): void
    {
        $this->actingAs($this->admin);
        $before = $this->snapshot();
        foreach ([
            [['name' => ''], 'name'], [['name' => str_repeat('A', 256)], 'name'], [['name' => ['invalid']], 'name'],
            [['email' => ''], 'email'], [['email' => 'invalid'], 'email'], [['email' => ['invalid']], 'email'],
            [['email' => $this->admin->email], 'email'],
            [['roles' => ['missing']], 'roles.0'], [['roles' => ['author', 'author']], 'roles.0'],
            [['roles' => 'admin'], 'roles'], [['roles' => [42]], 'roles.0'], [['roles' => null], 'roles'],
        ] as [$changes, $error]) {
            $this->from(route('users.edit', $this->target))
                ->put(route('users.update', $this->target), array_replace($this->validData(), $changes))
                ->assertRedirectToRoute('users.edit', $this->target)->assertSessionHasErrors($error);
            $this->assertSame($before, $this->snapshot());
            $edit = $this->get(route('users.edit', $this->target))->assertOk()->assertSee('role="alert"', false);
        }
        $edit->assertSee('Ролі мають бути масивом.');
    }

    public function test_roles_from_another_guard_are_not_offered_and_cannot_be_assigned(): void
    {
        // Change a fixture only; do not create any additional role or permission.
        Role::where('name', 'author')->update(['guard_name' => 'api']);
        $this->actingAs($this->admin);
        $response = $this->get(route('users.edit', $this->target))->assertOk();
        $this->assertSame(['admin'], $response->viewData('roles')->pluck('name')->all());
        $response->assertDontSee('value="author"', false);
        $before = $this->snapshot();
        $this->put(route('users.update', $this->target), ['roles' => ['author']] + $this->validData())
            ->assertSessionHasErrors('roles.0');
        $this->assertSame($before, $this->snapshot());
    }

    public function test_admin_cannot_remove_own_admin_role_and_data_is_not_partially_saved(): void
    {
        $this->actingAs($this->admin);
        $before = $this->snapshot();
        foreach ([[], ['roles' => []], ['roles' => ['author']]] as $roleData) {
            $this->from(route('users.edit', $this->admin))->put(route('users.update', $this->admin), $roleData + [
                'name' => 'Must not change', 'email' => 'must-not-change@example.test',
            ])->assertRedirectToRoute('users.edit', $this->admin)->assertSessionHasErrors('roles');
            $this->assertSame($before, $this->snapshot());
            $this->assertAuthenticatedAs($this->admin);
        }
        $this->get(route('users.edit', $this->admin))->assertOk()
            ->assertSee('Ви не можете зняти роль адміністратора із власного облікового запису.')
            ->assertSee('value="Must not change"', false);
    }

    public function test_admin_cannot_delete_self_via_either_controller_and_can_still_edit_profile_and_password(): void
    {
        $this->actingAs($this->admin)->get('/profile')->assertOk()
            ->assertDontSee('name="_method" value="delete"', false)
            ->assertDontSee('id="confirm-user-deletion"', false)
            ->assertSee('action="'.route('profile.update').'"', false)
            ->assertSee('action="'.route('password.update').'"', false);
        $before = $this->snapshot();
        foreach ([
            [route('users.destroy', $this->admin), []],
            [route('profile.destroy'), ['password' => 'password']],
            [route('profile.destroy'), ['password' => 'wrong']],
        ] as [$url, $data]) {
            $this->delete($url, $data)->assertForbidden();
            $this->assertSame($before, $this->snapshot());
            $this->assertAuthenticatedAs($this->admin);
        }
        $this->patch('/profile', ['name' => 'Updated profile', 'email' => $this->admin->email])
            ->assertRedirect('/profile')->assertSessionHasNoErrors();
        $this->put('/password', ['current_password' => 'password', 'password' => 'new-case5-password', 'password_confirmation' => 'new-case5-password'])
            ->assertSessionHasNoErrors();
        $this->assertSame('Updated profile', $this->admin->fresh()->name);
        $this->assertTrue(Hash::check('new-case5-password', $this->admin->fresh()->password));
        $this->assertTrue($this->admin->fresh()->hasRole('admin'));
    }

    public function test_deleting_another_user_preserves_news_translations_and_tags_without_an_author(): void
    {
        $this->target->givePermissionTo('updatePost');
        $unrelated = Blog::create(['title' => 'Unrelated news', 'user_id' => $this->author->id]);
        $this->actingAs($this->admin)->delete(route('users.destroy', $this->target))
            ->assertRedirectToRoute('users.index')->assertSessionHas('success');
        $this->assertNull($this->target->fresh());
        $news = $this->news->fresh();
        $this->assertNotNull($news);
        $this->assertNull($news->user_id);
        $this->assertSame('Retained news', $news->title);
        $this->assertSame('Retained translation', $news->translations->first()->title);
        $this->assertSame([$this->tag->getKey()], $news->filters->modelKeys());
        $this->assertSame($this->author->id, $unrelated->fresh()->user_id);
        $this->assertDatabaseMissing('model_has_roles', ['model_type' => User::class, 'model_id' => $this->target->id]);
        $this->assertDatabaseMissing('model_has_permissions', ['model_type' => User::class, 'model_id' => $this->target->id]);
        $this->get(route('blog.show', $news))->assertOk()->assertSee('Автор не вказаний');
    }

    public static function selfDeletingRoles(): array
    {
        return [['author'], ['member']];
    }

    #[DataProvider('selfDeletingRoles')]
    public function test_author_and_roleless_member_keep_self_deletion_through_profile(string $actor): void
    {
        $user = $this->{$actor};
        $news = Blog::create(['title' => 'Self deleted author news', 'user_id' => $user->id]);
        $this->actingAs($user)->get('/profile')->assertOk()
            ->assertSee('action="'.route('profile.destroy').'"', false)
            ->assertSee('name="_method" value="delete"', false);
        $this->delete('/profile', ['password' => 'password'])->assertRedirect('/')->assertSessionHasNoErrors();
        $this->assertGuest();
        $this->assertNull($user->fresh());
        $this->assertNull($news->fresh()->user_id);
    }

    public function test_forged_fields_cannot_change_password_direct_permissions_or_other_attributes(): void
    {
        $this->target->givePermissionTo('updatePost');
        $before = $this->target->fresh();
        $directPermissions = DB::table('model_has_permissions')->get()->map(fn ($row) => (array) $row)->all();
        $this->actingAs($this->admin)->put(route('users.update', $this->target), [
            'name' => 'Allowed name', 'email' => $this->target->email, 'roles' => ['author'],
            'password' => 'forged-password', 'permissions' => [], 'permission' => 'createPost',
            'id' => $this->admin->id, 'remember_token' => 'forged-token',
            'email_verified_at' => '2000-01-01', 'created_at' => '2000-01-01',
        ])->assertRedirectToRoute('users.index')->assertSessionHasNoErrors();
        $after = $this->target->fresh();
        foreach (['id', 'password', 'remember_token', 'email_verified_at', 'created_at'] as $attribute) {
            $this->assertEquals($before->getAttribute($attribute), $after->getAttribute($attribute));
        }
        $this->assertSame('Allowed name', $after->name);
        $this->assertSame($directPermissions, DB::table('model_has_permissions')->get()->map(fn ($row) => (array) $row)->all());
        $this->assertTrue($after->hasDirectPermission('updatePost'));
    }

    public function test_role_assignment_failure_rolls_back_user_data_verification_and_role_changes(): void
    {
        $this->actingAs($this->admin);
        $before = $this->snapshot();
        // The base test class guarantees SQLite :memory: before this test-only trigger.
        DB::unprepared("CREATE TRIGGER block_case5_role_insert BEFORE INSERT ON model_has_roles BEGIN SELECT RAISE(ABORT, 'case5 role assignment blocked'); END");
        $this->withoutExceptionHandling();
        try {
            $this->put(route('users.update', $this->target), $this->validData());
            $this->fail('Role synchronization must fail in this rollback test.');
        } catch (QueryException $exception) {
            $this->assertStringContainsString('case5 role assignment blocked', $exception->getMessage());
        }
        $this->assertSame($before, $this->snapshot());
    }

    private function validData(): array
    {
        return ['name' => 'Updated target', 'email' => 'updated.case5@example.test', 'roles' => ['admin']];
    }

    private function snapshot(): array
    {
        $snapshot = [];
        foreach (['users', 'roles', 'permissions', 'model_has_roles', 'model_has_permissions', 'role_has_permissions', 'blog', 'blog_translations', 'filter', 'blog_filter'] as $table) {
            $snapshot[$table] = DB::table($table)->get()->map(fn ($row) => (array) $row)->all();
        }

        return $snapshot;
    }
}
