<?php

namespace Tests\Feature;

use App\Models\Blog;
use App\Models\Category;
use App\Models\Filter;
use App\Models\User;
use Database\Seeders\RbacSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Tests\BreezeTestCase;

class BlogPolicyTest extends BreezeTestCase
{
    private User $author;

    private User $admin;

    private User $member;

    private Blog $own;

    private Blog $foreign;

    private Blog $legacy;

    private Category $category;

    private Filter $tag;

    protected function setUp(): void
    {
        parent::setUp();
        $this->createNewsTables();
        $this->seed(RbacSeeder::class);

        $this->author = User::factory()->create();
        $this->author->assignRole('author');
        $this->admin = User::factory()->create();
        $this->admin->assignRole('admin');
        $this->member = User::factory()->create();
        $other = User::factory()->create();
        $other->assignRole('author');
        $this->category = Category::create(['category_name' => 'Policy category']);
        $this->tag = Filter::create(['filter_name' => 'Policy tag']);

        $this->own = $this->news($this->author, 'Own news');
        $this->foreign = $this->news($other, 'Foreign news');
        $this->legacy = $this->news(null, 'Legacy news');
    }

    public function test_author_can_create_news_with_the_current_author_category_and_tags(): void
    {
        $this->actingAs($this->author)->get(route('blog.create'))->assertOk();
        $response = $this->post(route('blog.store'), [
            'title' => 'Created by author', 'user_id' => $this->admin->id,
            'category_id' => $this->category->getKey(), 'filters' => [$this->tag->getKey()],
        ])->assertSessionHasNoErrors();

        $blog = Blog::where('title', 'Created by author')->firstOrFail();
        $response->assertRedirectToRoute('blog.show', $blog);
        $this->assertSame($this->author->id, $blog->user_id);
        $this->assertSame($this->category->getKey(), $blog->category_id);
        $this->assertSame([$this->tag->getKey()], $blog->filters->modelKeys());
    }

    public function test_author_can_open_and_save_own_news_and_manage_own_tags(): void
    {
        $this->actingAs($this->author)->get(route('blog.edit', $this->own))->assertOk();
        foreach (['put', 'patch'] as $method) {
            $this->{$method}(route('blog.update', $this->own), [
                'title' => 'Updated own news', 'user_id' => $this->admin->id,
                'category_id' => $this->category->getKey(), 'filters' => [$this->tag->getKey()],
            ])->assertRedirectToRoute('blog.show', $this->own)->assertSessionHasNoErrors();
        }
        $this->get(route('blog.tags', $this->own))->assertOk();
        $this->post(route('blog.tags.store', $this->own), ['filters' => []])
            ->assertRedirectToRoute('blog.show', $this->own)->assertSessionHasNoErrors();

        $blog = $this->own->fresh();
        $this->assertSame('Updated own news', $blog->title);
        $this->assertSame($this->author->id, $blog->user_id);
        $this->assertSame($this->category->getKey(), $blog->category_id);
        $this->assertSame('English Own news', $blog->translations->first()->title);
        $this->assertCount(0, $blog->filters);
    }

    public function test_author_cannot_edit_foreign_or_unowned_news_or_bypass_tags(): void
    {
        $this->actingAs($this->author);
        $before = $this->contentSnapshot();
        foreach ([$this->foreign, $this->legacy] as $blog) {
            foreach ([
                ['get', route('blog.edit', $blog), []],
                ['put', route('blog.update', $blog), ['title' => 'Forbidden', 'user_id' => $this->author->id]],
                ['patch', route('blog.update', $blog), ['title' => []]],
                ['get', route('blog.tags', $blog), []],
                ['post', route('blog.tags.store', $blog), ['filters' => []]],
                ['post', route('blog.tags.store', $blog), ['filters' => 'invalid']],
            ] as [$method, $url, $data]) {
                $this->{$method}($url, $data)->assertForbidden();
                $this->assertSame($before, $this->contentSnapshot());
            }
        }
    }

    public function test_author_cannot_delete_even_own_news(): void
    {
        $this->actingAs($this->author);
        $before = $this->contentSnapshot();
        foreach ([$this->own, $this->foreign, $this->legacy] as $blog) {
            $this->delete(route('blog.destroy', $blog))->assertForbidden();
            $this->assertSame($before, $this->contentSnapshot());
        }
    }

    public function test_admin_can_edit_manage_tags_and_delete_news_of_any_author_or_without_author(): void
    {
        $this->actingAs($this->admin);
        $this->get(route('blog.admin'))->assertOk();
        $this->get(route('blog.create'))->assertOk();
        foreach ([$this->own, $this->foreign, $this->legacy, $this->news($this->admin, 'Admin news')] as $blog) {
            $authorId = $blog->user_id;
            $this->get(route('blog.edit', $blog))->assertOk();
            $this->patch(route('blog.update', $blog), ['title' => 'Admin update', 'user_id' => $this->admin->id])
                ->assertRedirectToRoute('blog.show', $blog)->assertSessionHasNoErrors();
            $this->assertSame($authorId, $blog->fresh()->user_id);
            $this->get(route('blog.tags', $blog))->assertOk();
            $this->post(route('blog.tags.store', $blog), ['filters' => [$this->tag->getKey()]])
                ->assertRedirectToRoute('blog.show', $blog)->assertSessionHasNoErrors();
            $this->assertSame([$this->tag->getKey()], $blog->fresh()->filters->modelKeys());
            $this->delete(route('blog.destroy', $blog))->assertRedirectToRoute('blog.index');
            $this->assertDatabaseMissing('blog', ['blog_id' => $blog->getKey()]);
        }
    }

    public function test_member_without_roles_or_permissions_is_denied_all_management_operations(): void
    {
        $this->actingAs($this->member);
        $before = $this->contentSnapshot();
        foreach ([
            ['get', route('blog.admin')], ['get', route('blog.create')],
            ['post', route('blog.store')], ['get', route('blog.edit', $this->own)],
            ['put', route('blog.update', $this->own)], ['patch', route('blog.update', $this->own)],
            ['get', route('blog.tags', $this->own)], ['post', route('blog.tags.store', $this->own)],
            ['delete', route('blog.destroy', $this->own)],
        ] as [$method, $url]) {
            $this->{$method}($url)->assertForbidden();
            $this->assertSame($before, $this->contentSnapshot());
        }
        $this->postJson(route('blog.store'), ['title' => 'Forbidden JSON'])->assertForbidden();
        $this->post(route('blog.update', $this->own), ['_method' => 'PUT', 'title' => 'Spoofed method'])->assertForbidden();
        $this->assertSame($before, $this->contentSnapshot());
    }

    public function test_direct_permissions_allow_create_and_global_update_without_granting_admin_role(): void
    {
        $this->member->givePermissionTo(['createPost', 'updateOwnPost']);
        $this->actingAs($this->member)->get(route('blog.create'))->assertOk();
        $this->get(route('blog.admin'))->assertForbidden();
        $own = $this->news($this->member, 'Member news');
        $this->get(route('blog.edit', $own))->assertOk();
        $this->get(route('blog.edit', $this->legacy))->assertForbidden();

        $this->member->syncPermissions(['updatePost']);
        $this->get(route('blog.create'))->assertForbidden();
        foreach ([$this->foreign, $this->legacy] as $blog) {
            $this->get(route('blog.edit', $blog))->assertOk();
            $this->put(route('blog.update', $blog), ['title' => 'Direct permission update'])
                ->assertRedirectToRoute('blog.show', $blog)->assertSessionHasNoErrors();
            $this->delete(route('blog.destroy', $blog))->assertForbidden();
        }
    }

    public function test_ownership_accepts_integer_and_string_ids_but_never_null_or_a_different_id(): void
    {
        $blog = new Blog;
        foreach ([$this->author->id, (string) $this->author->id] as $id) {
            $blog->user_id = $id;
            $this->assertTrue(Gate::forUser($this->author)->allows('update', $blog));
        }
        foreach ([null, $this->member->id, (string) $this->member->id] as $id) {
            $blog->user_id = $id;
            $this->assertFalse(Gate::forUser($this->author)->allows('update', $blog));
        }
        $this->author->roles->first()->revokePermissionTo('updateOwnPost');
        $this->author->unsetRelation('roles');
        $blog->user_id = $this->author->id;
        $this->assertFalse(Gate::forUser($this->author)->allows('update', $blog));
    }

    public function test_author_sees_all_admin_rows_but_only_own_update_and_tag_buttons_and_no_delete(): void
    {
        $response = $this->actingAs($this->author)->get(route('blog.admin'))->assertOk()
            ->assertSee('href="'.route('blog.create').'"', false);
        $this->assertSame(3, $response->viewData('blogs')->total());
        foreach ([$this->own, $this->foreign, $this->legacy] as $blog) {
            $response->assertSee($blog->title)->assertDontSee('action="'.route('blog.destroy', $blog).'"', false);
            foreach (['blog.edit', 'blog.tags'] as $route) {
                if ($blog->is($this->own)) {
                    $response->assertSee('href="'.route($route, $blog).'"', false);
                } else {
                    $response->assertDontSee('href="'.route($route, $blog).'"', false);
                }
            }
        }
    }

    public function test_public_pages_and_dashboard_buttons_match_author_admin_and_member_permissions(): void
    {
        $memberNews = $this->news($this->member, 'Member own news');
        foreach ([$this->author, $this->admin, $this->member] as $user) {
            $this->actingAs($user);
            $index = $this->get(route('blog.index'))->assertOk();
            $dashboard = $this->get(route('dashboard'));
            if ($user->is($this->member)) {
                $dashboard->assertForbidden()
                    ->assertDontSee('href="'.route('blog.create').'"', false)
                    ->assertDontSee('Member own news')
                    ->assertDontSee('href="'.route('blog.edit', ['blog' => $memberNews, 'lang' => 'uk']).'"', false);
            } else {
                $dashboard->assertOk()->assertSee('href="'.route('blog.create').'"', false);
            }
            $this->assertSame($user->hasAnyRole(['author', 'admin']), str_contains($index->getContent(), 'href="'.route('blog.create').'"'));
            $this->assertSame($user->hasAnyRole(['author', 'admin']), str_contains($index->getContent(), 'href="'.route('blog.admin').'"'));
            foreach ([$this->own, $this->foreign, $this->legacy, $memberNews] as $blog) {
                $response = $this->get(route('blog.show', $blog))->assertOk();
                $canUpdate = $user->is($this->admin) || ($user->is($this->author) && $blog->is($this->own));
                foreach (['blog.edit', 'blog.tags'] as $route) {
                    $this->assertSame($canUpdate, str_contains($response->getContent(), 'href="'.route($route, $blog).'"'));
                }
                $this->assertSame($user->is($this->admin), str_contains($response->getContent(), 'action="'.route('blog.destroy', $blog).'"'));
            }
            if ($user->is($this->author)) {
                $dashboard->assertSee('href="'.route('blog.edit', ['blog' => $this->own, 'lang' => 'uk']).'"', false);
            }
        }
        $response = $this->actingAs($this->admin)->get(route('blog.admin'))->assertOk();
        foreach ([$this->own, $this->foreign, $this->legacy] as $blog) {
            $response->assertSee('href="'.route('blog.edit', $blog).'"', false)
                ->assertSee('href="'.route('blog.tags', $blog).'"', false)
                ->assertSee('action="'.route('blog.destroy', $blog).'"', false);
        }
    }

    public function test_guests_keep_public_views_and_are_redirected_from_every_management_operation(): void
    {
        $this->get(route('blog.index'))->assertOk()->assertDontSee('href="'.route('blog.create').'"', false);
        $this->get(route('blog.show', $this->own))->assertOk()->assertSee('Own news')
            ->assertDontSee('href="'.route('blog.edit', $this->own).'"', false)
            ->assertDontSee('href="'.route('blog.tags', $this->own).'"', false)
            ->assertDontSee('action="'.route('blog.destroy', $this->own).'"', false);
        foreach ([
            ['get', route('blog.admin')], ['get', route('blog.create')], ['post', route('blog.store')],
            ['get', route('blog.edit', $this->own)], ['put', route('blog.update', $this->own)],
            ['patch', route('blog.update', $this->own)], ['delete', route('blog.destroy', $this->own)],
            ['get', route('blog.tags', $this->own)], ['post', route('blog.tags.store', $this->own)],
        ] as [$method, $url]) {
            $this->{$method}($url)->assertRedirectToRoute('login');
        }
    }

    private function news(?User $author, string $title): Blog
    {
        $blog = Blog::create(['title' => $title, 'user_id' => $author?->id, 'category_id' => $this->category->getKey()]);
        $blog->filters()->attach($this->tag);
        $blog->translations()->create(['locale' => 'en', 'title' => 'English '.$title]);

        return $blog;
    }

    private function contentSnapshot(): array
    {
        $snapshot = [];
        foreach (['users', 'blog', 'category', 'blog_translations', 'filter', 'blog_filter'] as $table) {
            $snapshot[$table] = DB::table($table)->get()->map(fn ($row) => (array) $row)->all();
        }

        return $snapshot;
    }
}
