<?php

namespace Tests\Feature;

use App\Models\Blog;
use App\Models\Computer;
use App\Models\Country;
use App\Models\Filter;
use App\Models\User;
use Database\Seeders\RbacSeeder;
use Illuminate\Auth\Events\Registered;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Hash;
use PHPUnit\Framework\Attributes\DataProvider;
use Spatie\Permission\Exceptions\RoleDoesNotExist;
use Spatie\Permission\Middleware\PermissionMiddleware;
use Spatie\Permission\Middleware\RoleMiddleware;
use Spatie\Permission\Models\Role;
use Tests\BreezeTestCase;

class RoleAccessTest extends BreezeTestCase
{
    private User $author;

    private User $admin;

    private User $member;

    private Blog $own;

    private Blog $foreign;

    private Computer $computer;

    private Country $country;

    private Filter $tag;

    protected function setUp(): void
    {
        parent::setUp();
        $this->createNewsTables();
        $this->seed(RbacSeeder::class);
        $this->author = User::factory()->create(['name' => 'Cabinet author']);
        $this->author->assignRole('author');
        $this->admin = User::factory()->create(['name' => 'Cabinet admin']);
        $this->admin->assignRole('admin');
        $this->member = User::factory()->create();
        $other = User::factory()->create();
        $other->assignRole('author');
        $this->own = Blog::create(['title' => 'Own cabinet news', 'user_id' => $this->author->id]);
        $this->foreign = Blog::create(['title' => 'Foreign cabinet news', 'user_id' => $other->id]);
        Blog::create(['title' => 'Legacy cabinet news']);
        $this->computer = Computer::create($this->payload('computers'));
        $this->country = Country::create(['code' => 'UA', 'name' => 'Ukraine', 'population' => 100]);
        $this->tag = Filter::create(['filter_name' => 'Cabinet tag']);
    }

    public function test_global_admin_rule_and_null_fallback_preserve_policy_checks_for_other_users(): void
    {
        Gate::define('case4Probe', fn (User $user): bool => false);
        $this->assertTrue(Gate::forUser($this->admin)->allows('case4Probe'));
        $this->assertFalse(Gate::forUser($this->author)->allows('case4Probe'));
        $this->assertTrue(Gate::forUser($this->author)->allows('create', Blog::class));
        $this->assertTrue(Gate::forUser($this->author)->allows('update', $this->own));
        $this->assertFalse(Gate::forUser($this->author)->allows('update', $this->foreign));
        $this->assertFalse(Gate::forUser($this->member)->allows('create', Blog::class));
        foreach ([$this->admin, $this->author, $this->member] as $user) {
            $this->assertSame($user->is($this->admin), Gate::forUser($user)->allows('viewStats'));
        }
        Role::findByName('admin', 'web')->syncPermissions([]);
        $this->admin->unsetRelation('roles');
        $this->assertFalse($this->admin->hasPermissionTo('updatePost'));
        $this->assertTrue(Gate::forUser($this->admin)->allows('update', $this->foreign));
        $this->get('/')->assertOk();
        $aliases = app('router')->getMiddleware();
        $this->assertSame(RoleMiddleware::class, $aliases['role']);
        $this->assertSame(PermissionMiddleware::class, $aliases['permission']);
    }

    public function test_user_update_and_delete_defer_to_a_policy_even_for_an_admin(): void
    {
        foreach (['update', 'delete'] as $ability) {
            $this->assertSame($ability === 'update', Gate::forUser($this->admin)->allows($ability, $this->admin));
        }
        // A restrictive policy must still override the global admin rule.
        Gate::policy(User::class, AccountRestrictionsStub::class);
        foreach (['update', 'delete'] as $ability) {
            $this->assertFalse(Gate::forUser($this->admin)->allows($ability, $this->admin));
            $this->assertTrue(Gate::forUser($this->admin)->allows($ability, $this->author));
            $this->assertFalse(Gate::forUser($this->author)->allows($ability, $this->admin));
        }
    }

    public static function registrationInputs(): array
    {
        return [
            'normal registration' => [[]],
            'forged privileges' => [['role' => 'admin', 'roles' => ['admin'], 'permissions' => ['updatePost'], 'is_admin' => true]],
        ];
    }

    #[DataProvider('registrationInputs')]
    public function test_registration_assigns_only_author_and_ignores_forged_privileges(array $extra): void
    {
        Event::fake([Registered::class]);
        $this->post('/register', $extra + $this->registrationData())->assertRedirect('/dashboard')->assertSessionHasNoErrors();
        $user = User::where('email', 'case4.registration@example.test')->firstOrFail();
        $this->assertSame(['author'], $user->getRoleNames()->all());
        $this->assertTrue(Hash::check('case4-password', $user->password));
        $this->assertAuthenticatedAs($user);
        Event::assertDispatched(Registered::class, fn ($event) => $event->user->is($user) && $event->user->hasRole('author'));
        $this->assertCount(0, $this->member->fresh()->roles);
    }

    public function test_missing_author_role_rolls_back_registration_without_login_or_event(): void
    {
        Role::findByName('author', 'web')->delete();
        Event::fake([Registered::class]);
        $before = User::count();
        $this->withoutExceptionHandling();
        try {
            $this->post('/register', $this->registrationData());
            $this->fail('Registration must fail when the seeded author role is missing.');
        } catch (RoleDoesNotExist $exception) {
            $this->assertStringContainsString('author', $exception->getMessage());
        }
        $this->assertSame($before, User::count());
        $this->assertDatabaseMissing('users', ['email' => 'case4.registration@example.test']);
        $this->assertDatabaseMissing('roles', ['name' => 'author']);
        $this->assertGuest();
        Event::assertNotDispatched(Registered::class);
    }

    public static function cabinetPaths(): array
    {
        return [['/dashboard'], ['/cabinet']];
    }

    #[DataProvider('cabinetPaths')]
    public function test_author_cabinet_preserves_own_news_pagination_localization_and_buttons(string $path): void
    {
        $this->own->translations()->create(['locale' => 'en', 'title' => 'English own news']);
        for ($index = 2; $index <= 12; $index++) {
            Blog::create(['title' => 'Own news '.$index, 'user_id' => $this->author->id]);
        }
        $this->actingAs($this->author);
        $first = $this->get($path.'?lang=en&user_id='.$this->member->id)->assertOk()
            ->assertViewHas('isAdmin', false)->assertViewHas('newsCount', 12)
            ->assertSee('Cabinet author')->assertSee('Роль: Автор')
            ->assertDontSee('Foreign cabinet news')->assertDontSee('Legacy cabinet news');
        $this->assertSame(10, $first->viewData('blogs')->perPage());
        $this->assertTrue($first->viewData('blogs')->every(fn ($blog) => $blog->user_id === $this->author->id));
        $second = $this->get($path.'?lang=en&page=2')->assertOk()->assertSee('English own news')
            ->assertSee('href="'.route('blog.edit', ['blog' => $this->own, 'lang' => 'en']).'"', false);
        $this->assertCount(2, $second->viewData('blogs'));
        $this->get($path.'?lang=en&page=99')->assertOk()
            ->assertSee('href="'.url($path).'?lang=en"', false);
    }

    public function test_admin_and_dual_role_cabinets_show_global_news_and_author_counts_on_both_urls(): void
    {
        foreach ([['admin'], ['author', 'admin']] as $roles) {
            $this->admin->syncRoles($roles);
            foreach (['/dashboard', '/cabinet'] as $path) {
                $this->actingAs($this->admin)->get($path)->assertOk()->assertViewHas('isAdmin', true)
                    ->assertViewHas('newsCount', 3)->assertViewHas('authorCount', count($roles) === 2 ? 3 : 2)
                    ->assertSee('Cabinet admin')->assertSee('Роль: Адміністратор')
                    ->assertSee('Усього новин: 3')
                    ->assertSee('href="'.route('blog.admin').'"', false)
                    ->assertSee('href="'.route('users.index').'"', false)
                    ->assertSee('href="'.route('stats.pages').'"', false);
            }
        }
    }

    public function test_roleless_users_cannot_open_cabinets_but_can_use_profile_and_guests_are_redirected(): void
    {
        foreach (['/dashboard', '/cabinet'] as $path) {
            $this->get($path)->assertRedirectToRoute('login');
        }
        $this->actingAs($this->member);
        foreach (['/dashboard', '/cabinet'] as $path) {
            $this->get($path)->assertForbidden();
        }
        $this->get('/profile')->assertOk();
        $this->patch('/profile', ['name' => 'Updated member', 'email' => $this->member->email])
            ->assertRedirect('/profile')->assertSessionHasNoErrors();
        $this->assertSame('Updated member', $this->member->fresh()->name);
    }

    public static function restrictedRoles(): array
    {
        return [['author'], ['member']];
    }

    #[DataProvider('restrictedRoles')]
    public function test_non_admins_cannot_access_admin_resources_and_forbidden_requests_preserve_data(string $role): void
    {
        $this->actingAs($this->{$role});
        $before = $this->snapshot();
        foreach (['computers' => $this->computer, 'country' => $this->country, 'filters' => $this->tag] as $resource => $model) {
            foreach ([
                ['get', route($resource.'.create')], ['post', route($resource.'.store')],
                ['get', route($resource.'.edit', $model)], ['put', route($resource.'.update', $model)],
                ['patch', route($resource.'.update', $model)], ['delete', route($resource.'.destroy', $model)],
            ] as [$method, $url]) {
                $this->{$method}($url, $this->payload($resource))->assertForbidden();
                $this->assertSame($before, $this->snapshot());
            }
        }
        foreach (['filters.index', 'stats.pages', 'stats.detail', 'stats.filters', 'users.index'] as $route) {
            $this->get(route($route))->assertForbidden();
        }
        $this->assertSame($before, $this->snapshot());
    }

    public function test_admin_can_manage_other_resources_and_access_all_stats_and_users(): void
    {
        $this->actingAs($this->admin);
        foreach (['computers' => Computer::class, 'country' => Country::class, 'filters' => Filter::class] as $resource => $modelClass) {
            $payload = $this->payload($resource);
            $nameField = $resource === 'filters' ? 'filter_name' : 'name';
            $payload[$nameField] = 'Created admin record';
            $this->get(route($resource.'.create'))->assertOk();
            $this->post(route($resource.'.store'), $payload)->assertRedirect()->assertSessionHasNoErrors();
            $model = $modelClass::where($nameField, $payload[$nameField])->latest($modelClass === Filter::class ? 'filter_id' : 'id')->firstOrFail();
            $this->get(route($resource.'.edit', $model))->assertOk();
            $this->patch(route($resource.'.update', $model), [$nameField => 'Updated admin record'] + $payload)
                ->assertRedirect()->assertSessionHasNoErrors();
            $this->assertSame('Updated admin record', $model->fresh()->getAttribute($nameField));
            $this->delete(route($resource.'.destroy', $model))->assertRedirect();
            $this->assertNull($model->fresh());
        }
        foreach (['filters.index', 'stats.pages', 'stats.detail', 'stats.filters', 'users.index'] as $route) {
            $this->get(route($route))->assertOk();
        }
    }

    public function test_menus_public_buttons_and_logout_match_roles_in_both_layouts(): void
    {
        foreach ([$this->author, $this->admin, $this->member] as $user) {
            $this->actingAs($user);
            foreach (['/', '/profile'] as $path) {
                $response = $this->get($path)->assertOk();
                foreach (['filters.index', 'stats.pages', 'users.index'] as $route) {
                    $this->assertSame($user->is($this->admin), str_contains($response->getContent(), 'href="'.route($route).'"'));
                }
                $this->assertSame(! $user->is($this->member), str_contains($response->getContent(), 'href="'.route('dashboard').'"'));
                $response->assertSee('href="'.route('profile.edit').'"', false)
                    ->assertSee('method="POST" action="'.route('logout').'"', false)->assertSee('name="_token"', false);
            }
            foreach (['computers' => $this->computer, 'country' => $this->country] as $resource => $model) {
                $index = $this->get(route($resource.'.index'))->assertOk();
                $show = $this->get(route($resource.'.show', $model))->assertOk();
                $this->assertSame($user->is($this->admin), str_contains($index->getContent(), 'href="'.route($resource.'.create').'"'));
                $this->assertSame($user->is($this->admin), str_contains($show->getContent(), 'href="'.route($resource.'.edit', $model).'"'));
                $this->assertSame($user->is($this->admin), str_contains($show->getContent(), 'action="'.route($resource.'.destroy', $model).'"'));
            }
            $this->get(route('blog.index', ['filter' => $this->tag->getKey()]))->assertOk();
            $this->get(route('blog.show', $this->own))->assertOk();
        }
    }

    private function registrationData(): array
    {
        return ['name' => 'New case4 author', 'email' => 'case4.registration@example.test', 'password' => 'case4-password', 'password_confirmation' => 'case4-password'];
    }

    private function payload(string $resource): array
    {
        return match ($resource) {
            'computers' => ['name' => 'Managed computer', 'cpu' => 'CPU', 'gpu' => 'GPU', 'ram_gb' => 16, 'storage_gb' => 512, 'hourly_rate' => '50.00', 'status' => 'available'],
            'country' => ['code' => 'ZZ', 'name' => 'Managed country', 'population' => 100],
            'filters' => ['filter_name' => 'Managed tag'],
        };
    }

    private function snapshot(): array
    {
        $snapshot = [];
        foreach (['users', 'computers', 'country', 'blog', 'filter', 'blog_filter', 'roles', 'permissions', 'model_has_roles'] as $table) {
            $snapshot[$table] = DB::table($table)->get()->map(fn ($row) => (array) $row)->all();
        }

        return $snapshot;
    }
}

class AccountRestrictionsStub
{
    public function update(User $actor, User $target): bool
    {
        return $actor->hasRole('admin') && ! $actor->is($target);
    }

    public function delete(User $actor, User $target): bool
    {
        return $this->update($actor, $target);
    }
}
