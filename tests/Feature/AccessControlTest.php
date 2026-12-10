<?php

namespace Tests\Feature;

use App\Models\Blog;
use App\Models\Computer;
use App\Models\Country;
use App\Models\Filter;
use App\Models\User;
use Database\Seeders\RbacSeeder;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\BreezeTestCase;

class AccessControlTest extends BreezeTestCase
{
    private User $member;
    private Blog $blog;
    private Computer $computer;
    private Country $country;
    private Filter $filter;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RbacSeeder::class);

        foreach ([
            '2026_11_27_000000_create_category_table.php',
            '2026_11_27_000001_create_blog_table.php',
            '2026_11_27_000002_create_blog_translations_table.php',
            '2026_12_01_000000_create_filter_table.php',
            '2026_12_01_000001_create_blog_filter_table.php',
        ] as $migrationFile) {
            (require database_path('migrations/'.$migrationFile))->up();
        }

        $this->member = User::factory()->create(['name' => 'Signed In Member']);
        $this->member->assignRole('admin');
        $this->blog = Blog::create(['title' => 'Public CyberZone news']);
        $this->filter = Filter::create(['filter_name' => 'CyberZone tag']);
        $this->computer = Computer::create($this->computerData('Public PC'));
        $this->country = Country::create(['code' => 'UA', 'name' => 'Ukraine', 'population' => 100]);
    }

    public static function protectedEndpoints(): array
    {
        $cases = [];
        foreach (['blog' => 'blog', 'computers' => 'computer', 'country' => 'country', 'filters' => 'filter'] as $resource => $parameter) {
            foreach ([
                ['get', "/$resource/create"], ['post', "/$resource"],
                ['get', "/$resource/{{$parameter}}/edit"],
                ['put', "/$resource/{{$parameter}}"], ['patch', "/$resource/{{$parameter}}"],
                ['delete', "/$resource/{{$parameter}}"],
            ] as [$method, $uri]) {
                $cases["$method $uri"] = [$method, $uri];
            }
        }
        foreach (['/blog/admin', '/blog/{blog}/tags', '/filters', '/stats', '/stats/detail', '/stats/filters', '/users'] as $uri) {
            $cases["get $uri"] = ['get', $uri];
        }
        $cases['post tags'] = ['post', '/blog/{blog}/tags'];

        return $cases;
    }

    #[DataProvider('protectedEndpoints')]
    public function test_guests_cannot_access_or_mutate_protected_resources(string $method, string $uri): void
    {
        $before = $this->domainSnapshot();

        $response = $method === 'get'
            ? $this->get($this->uri($uri))
            : $this->{$method}($this->uri($uri), $this->payload($uri));
        $response->assertRedirectToRoute('login')->assertSessionHasNoErrors();

        $this->assertSame($before, $this->domainSnapshot());
        $this->assertGuest();
    }

    #[DataProvider('protectedEndpoints')]
    public function test_authenticated_admin_can_access_protected_operations(string $method, string $uri): void
    {
        $this->actingAs($this->member);
        $response = $method === 'get'
            ? $this->get($this->uri($uri))
            : $this->{$method}($this->uri($uri), $this->payload($uri));

        if ($method === 'get') {
            $response->assertOk();
        } else {
            $response->assertRedirect()->assertSessionHasNoErrors();
            $this->assertNotSame(route('login'), $response->headers->get('Location'));
        }

        $this->assertAuthenticatedAs($this->member);
    }

    public static function publicEndpoints(): array
    {
        return array_map(fn ($uri) => [$uri], [
            '/', '/about', '/say', '/say/hello', '/entry', '/contact',
            '/blog', '/blog/{blog}', '/blog?filter={filter}&lang=en',
            '/computers', '/computers/{computer}', '/country', '/country/{country}',
        ]);
    }

    #[DataProvider('publicEndpoints')]
    public function test_guests_can_view_public_pages(string $uri): void
    {
        $this->get($this->uri($uri))->assertOk();
        $this->assertGuest();
    }

    public function test_entry_and_contact_posts_remain_public(): void
    {
        $this->post('/entry', ['name' => 'Guest', 'email' => 'guest@example.test'])->assertOk();
        $this->post('/contact', ['name' => 'Guest', 'email' => 'guest@example.test', 'message' => 'Public question'])->assertOk();
        $this->assertGuest();
    }

    public function test_json_and_method_spoofing_cannot_bypass_authentication(): void
    {
        $before = $this->domainSnapshot();
        $this->postJson('/blog', ['title' => 'Unauthorized'])->assertUnauthorized();

        foreach (['PUT', 'PATCH', 'DELETE'] as $method) {
            foreach (['/blog/{blog}', '/computers/{computer}', '/country/{country}', '/filters/{filter}'] as $uri) {
                $this->post($this->uri($uri), ['_method' => $method] + $this->payload($uri))->assertRedirectToRoute('login');
            }
        }

        $this->assertSame($before, $this->domainSnapshot());
    }

    public function test_login_returns_to_the_requested_get_page_and_logout_blocks_it_again(): void
    {
        $requested = route('blog.admin', ['lang' => 'en', 'sort' => 'title']);
        $this->get($requested)->assertRedirectToRoute('login')->assertSessionHas('url.intended', $requested);

        $this->post('/login', ['email' => $this->member->email, 'password' => 'password'])->assertRedirect($requested);
        $this->get($requested)->assertOk();
        $this->post('/logout')->assertRedirect('/');
        $this->assertGuest();
        $this->get($requested)->assertRedirectToRoute('login');
        $this->get('/users')->assertRedirectToRoute('login');
        $this->get('/')->assertOk();
        $this->get('/logout')->assertMethodNotAllowed();
    }

    public function test_navigation_changes_with_authentication_and_logout_is_a_csrf_post_form(): void
    {
        $guest = $this->get('/')->assertOk();
        foreach (['login', 'register', 'blog.index', 'computers.index', 'country.index'] as $name) {
            $guest->assertSee('href="'.route($name).'"', false);
        }
        foreach (['blog.admin', 'filters.index', 'stats.pages', 'users.index', 'dashboard', 'logout'] as $name) {
            $guest->assertDontSee('href="'.route($name).'"', false);
        }

        $member = $this->actingAs($this->member)->get('/')->assertOk()->assertSee('Signed In Member');
        foreach (['blog.admin', 'filters.index', 'stats.pages', 'users.index', 'dashboard', 'blog.index'] as $name) {
            $member->assertSee('href="'.route($name).'"', false);
        }
        $member->assertDontSee('href="'.route('login').'"', false)
            ->assertDontSee('href="'.route('register').'"', false)
            ->assertDontSee('href="'.route('logout').'"', false)
            ->assertSee('method="POST" action="'.route('logout').'"', false)
            ->assertSee('name="_token"', false);
    }

    public static function resourcePages(): array
    {
        return [['blog', 'blog'], ['computers', 'computer'], ['country', 'country']];
    }

    #[DataProvider('resourcePages')]
    public function test_administrative_buttons_are_hidden_from_guests_and_shown_to_admin(string $resource, string $parameter): void
    {
        $model = $this->{$parameter};
        $index = $this->get(route($resource.'.index'))->assertOk();
        $show = $this->get(route($resource.'.show', $model))->assertOk();
        $index->assertDontSee('href="'.route($resource.'.create').'"', false)
            ->assertDontSee('href="'.route($resource.'.edit', $model).'"', false);
        $show->assertDontSee('href="'.route($resource.'.edit', $model).'"', false)
            ->assertDontSee('action="'.route($resource.'.destroy', $model).'"', false);
        if ($resource === 'blog') {
            $index->assertDontSee('href="'.route('blog.admin').'"', false);
            $show->assertDontSee('href="'.route('blog.tags', $model).'"', false);
        }

        $this->actingAs($this->member)->get(route($resource.'.index'))->assertOk()
            ->assertSee('href="'.route($resource.'.create').'"', false);
        $this->get(route($resource.'.show', $model))->assertOk()
            ->assertSee('href="'.route($resource.'.edit', $model).'"', false)
            ->assertSee('action="'.route($resource.'.destroy', $model).'"', false);
    }

    private function uri(string $uri): string
    {
        return strtr($uri, [
            '{blog}' => $this->blog->getKey(), '{computer}' => $this->computer->getKey(),
            '{country}' => $this->country->getKey(), '{filter}' => $this->filter->getKey(),
        ]);
    }

    private function payload(string $uri): array
    {
        return match (true) {
            str_starts_with($uri, '/blog') => ['title' => 'Updated news', 'filters' => [$this->filter->getKey()]],
            str_starts_with($uri, '/computers') => $this->computerData('Updated PC'),
            str_starts_with($uri, '/country') => ['code' => 'ZZ', 'name' => 'Updated country', 'population' => 200],
            str_starts_with($uri, '/filters') => ['filter_name' => 'Updated tag'],
            default => [],
        };
    }

    private function computerData(string $name): array
    {
        return ['name' => $name, 'cpu' => 'CPU', 'gpu' => 'GPU', 'ram_gb' => 16, 'storage_gb' => 512, 'hourly_rate' => '50.00', 'status' => 'available'];
    }

    private function domainSnapshot(): array
    {
        $snapshot = [];
        foreach (['users', 'password_reset_tokens', 'country', 'computers', 'category', 'blog', 'blog_translations', 'filter', 'blog_filter'] as $table) {
            $snapshot[$table] = DB::table($table)->get()->map(fn ($row) => (array) $row)->all();
        }

        return $snapshot;
    }
}
