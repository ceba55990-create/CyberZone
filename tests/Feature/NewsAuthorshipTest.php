<?php

namespace Tests\Feature;

use App\Models\Blog;
use App\Models\Category;
use App\Models\Filter;
use App\Models\User;
use Database\Seeders\RbacSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\BreezeTestCase;

class NewsAuthorshipTest extends BreezeTestCase
{
    private User $member;
    private User $other;
    private Category $category;
    private Filter $filter;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RbacSeeder::class);
        $this->createNewsTables();
        Schema::enableForeignKeyConstraints();

        $this->member = User::factory()->create(['name' => 'CyberZone Member']);
        $this->other = User::factory()->create(['name' => 'Other Author', 'email' => 'private-author@example.test', 'remember_token' => 'private-author-token']);
        $this->member->assignRole('author');
        $this->other->assignRole('author');
        $this->category = Category::create(['category_name' => 'CyberZone category']);
        $this->filter = Filter::create(['filter_name' => 'CyberZone tag']);
    }

    #[DataProvider('forgedAuthors')]
    public function test_store_always_uses_the_authenticated_author_and_keeps_category_and_tags(string $attempt): void
    {
        $payload = ['title' => 'Created news', 'category_id' => $this->category->getKey(), 'filters' => [$this->filter->getKey()]];
        if ($attempt !== 'omitted') {
            $payload['user_id'] = match ($attempt) {
                'other user' => $this->other->id,
                'null' => null,
                'unknown user' => 999999,
                'array' => ['id' => $this->other->id],
                default => 0,
            };
        }

        $response = $this->actingAs($this->member)->post(route('blog.store'), $payload)->assertSessionHasNoErrors();
        $blog = Blog::where('title', 'Created news')->firstOrFail();
        $response->assertRedirectToRoute('blog.show', $blog);
        $this->assertSame($this->member->id, $blog->user_id);
        $this->assertSame($this->category->getKey(), $blog->category_id);
        $this->assertTrue($blog->author->is($this->member));
        $this->assertSame([$this->filter->getKey()], $blog->filters->modelKeys());
        $this->assertDatabaseCount('blog', 1);
    }

    public static function forgedAuthors(): array
    {
        return array_map(fn ($attempt) => [$attempt], ['omitted', 'other user', 'null', 'unknown user', 'array', 'zero']);
    }

    #[DataProvider('updates')]
    public function test_update_preserves_the_original_or_null_author_and_translations(string $method, bool $legacy): void
    {
        $this->other->syncRoles('admin');
        $blog = $this->news($legacy ? null : $this->member, 'Original title');
        $blog->translations()->create(['locale' => 'en', 'title' => 'Original English title']);
        $originalDate = $blog->dt_created->toDateTimeString();

        $this->actingAs($this->other)->{$method}(route('blog.update', $blog), [
            'title' => 'Edited title', 'user_id' => $this->other->id,
            'category_id' => $this->category->getKey(), 'filters' => [$this->filter->getKey()],
        ])->assertRedirectToRoute('blog.show', $blog)->assertSessionHasNoErrors();

        $blog->refresh();
        $this->assertSame($legacy ? null : $this->member->id, $blog->user_id);
        $this->assertSame('Edited title', $blog->title);
        $this->assertSame($originalDate, $blog->dt_created->toDateTimeString());
        $this->assertSame('Original English title', $blog->translations->first()->title);
        $this->assertSame([$this->filter->getKey()], $blog->filters->modelKeys());
    }

    public static function updates(): array
    {
        return [['put', false], ['patch', false], ['put', true], ['patch', true]];
    }

    public function test_admin_can_edit_and_delete_another_authors_news(): void
    {
        $this->member->syncRoles('admin');
        $blog = $this->news($this->other, 'Other authors news');
        $this->actingAs($this->member)->get(route('blog.edit', $blog))->assertOk();
        $this->delete(route('blog.destroy', $blog))->assertRedirectToRoute('blog.index');
        $this->assertDatabaseMissing('blog', ['blog_id' => $blog->getKey()]);
    }

    public function test_dashboard_counts_and_paginates_only_the_current_users_news(): void
    {
        $ids = [];
        for ($number = 1; $number <= 12; $number++) {
            $ids[] = $this->news($this->member, sprintf('My news %02d', $number))->getKey();
        }
        $other = $this->news($this->other, 'Private other news');
        $legacy = $this->news(null, 'Legacy anonymous news');
        $expected = array_reverse($ids);

        $first = $this->actingAs($this->member)->get('/dashboard?user_id='.$this->other->id)->assertOk()
            ->assertViewHas('newsCount', 12)
            ->assertSee('CyberZone Member')->assertSee('CyberZone category')
            ->assertSee('09.12.2026 18:00');
        $this->assertSame(10, $first->viewData('blogs')->perPage());
        $this->assertSame(array_slice($expected, 0, 10), $first->viewData('blogs')->modelKeys());
        foreach ($first->viewData('blogs') as $blog) {
            $first->assertSee('href="'.route('blog.show', ['blog' => $blog, 'lang' => 'uk']).'"', false)
                ->assertSee('href="'.route('blog.edit', ['blog' => $blog, 'lang' => 'uk']).'"', false);
        }
        $second = $this->get('/dashboard?page=2')->assertOk()->assertViewHas('newsCount', 12);
        $this->assertSame(array_slice($expected, 10), $second->viewData('blogs')->modelKeys());
        foreach ([$first, $second] as $response) {
            $response->assertDontSee($other->title)->assertDontSee($legacy->title);
        }
        $this->assertNull($legacy->fresh()->user_id);
        $this->get('/dashboard?page=99')->assertOk()->assertViewHas('newsCount', 12)
            ->assertSee(__('No news on this page.'))->assertSee(__('Back to the first page'));
    }

    #[DataProvider('interfaceLocales')]
    public function test_empty_dashboard_and_greeting_are_localized(string $locale): void
    {
        app()->setLocale($locale);
        $this->news($this->other, 'Another authors news');
        $this->news(null, 'Legacy news');

        $this->actingAs($this->member)->get('/dashboard')->assertOk()
            ->assertViewHas('newsCount', 0)
            ->assertSee($locale === 'uk' ? 'Вітаємо, CyberZone Member!' : 'Welcome, CyberZone Member!')
            ->assertSee($locale === 'uk' ? 'Мої новини' : 'My news')
            ->assertSee($locale === 'uk' ? 'Ви ще не створили жодної новини.' : "You haven't created any news yet.")
            ->assertSee('href="'.route('blog.create').'"', false)
            ->assertDontSee('Another authors news')->assertDontSee('Legacy news');
    }

    public static function interfaceLocales(): array
    {
        return [['uk'], ['en']];
    }

    #[DataProvider('newsLocales')]
    public function test_dashboard_news_language_remains_independent_of_interface_language(string $uiLocale, string $newsLocale): void
    {
        app()->setLocale($uiLocale);
        $blog = $this->news($this->member, 'Українська назва');
        $blog->translations()->create(['locale' => 'en', 'title' => 'English title']);
        for ($number = 1; $number <= 10; $number++) {
            $this->news($this->member, 'Additional news '.$number);
        }

        $response = $this->actingAs($this->member)->get('/dashboard?lang='.$newsLocale)->assertOk()
            ->assertSee($uiLocale === 'uk' ? 'Мої новини' : 'My news')
            ->assertSee('lang='.$newsLocale.'&amp;page=2', false);
        $second = $this->get('/dashboard?lang='.$newsLocale.'&page=2')->assertOk()
            ->assertSee($newsLocale === 'uk' ? 'Українська назва' : 'English title')
            ->assertSee('href="'.route('blog.show', ['blog' => $blog, 'lang' => $newsLocale]).'"', false);
        $this->assertSame($uiLocale, app()->getLocale());
        $this->assertSame($newsLocale, $response->viewData('lang'));
        $this->assertSame(11, $second->viewData('blogs')->total());
    }

    public static function newsLocales(): array
    {
        return [['uk', 'uk'], ['uk', 'en'], ['en', 'uk'], ['en', 'en']];
    }

    public function test_dashboard_eager_loads_categories_and_translations_with_bounded_queries(): void
    {
        $this->news($this->member, 'First news');
        $this->actingAs($this->member);
        DB::enableQueryLog();

        try {
            foreach ([1, 10] as $count) {
                if ($count === 10) {
                    for ($number = 2; $number <= 10; $number++) {
                        $this->news($this->member, 'News '.$number);
                    }
                }
                DB::flushQueryLog();
                $response = $this->get('/dashboard')->assertOk();
                $queries = collect(DB::getQueryLog())->pluck('query');
                $this->assertCount(1, $queries->filter(fn ($sql) => str_contains($sql, 'from "category"')));
                $this->assertCount(1, $queries->filter(fn ($sql) => str_contains($sql, 'from "blog_translations"')));
                foreach ($response->viewData('blogs') as $blog) {
                    $this->assertTrue($blog->relationLoaded('category'));
                    $this->assertTrue($blog->relationLoaded('translations'));
                }
            }
        } finally {
            DB::disableQueryLog();
            DB::flushQueryLog();
        }
    }

    public function test_public_and_admin_pages_expose_the_author_name_without_private_fields(): void
    {
        $this->other->update(['name' => '<script>alert("author")</script>']);
        $blog = $this->news($this->other, 'Public news');

        foreach ([route('blog.index'), route('blog.show', $blog)] as $url) {
            $response = $this->get($url)->assertOk()->assertSee($this->other->name)->assertDontSee($this->other->name, false);
            foreach ([$this->other->email, $this->other->password, $this->other->remember_token] as $private) {
                $response->assertDontSee($private);
            }
        }
        $response = $this->actingAs($this->member)->get(route('blog.admin'))->assertOk()->assertSee($this->other->name);
        foreach ([$this->other->email, $this->other->password, $this->other->remember_token] as $private) {
            $response->assertDontSee($private);
        }
        $this->assertSame(['id', 'name'], array_keys($response->viewData('blogs')->first()->author->getAttributes()));
    }

    #[DataProvider('interfaceLocales')]
    public function test_legacy_news_keep_a_null_author_and_show_the_localized_placeholder(string $locale): void
    {
        app()->setLocale($locale === 'uk' ? 'en' : 'uk');
        $blog = $this->news(null, 'Legacy news');
        $expected = $locale === 'uk' ? 'Автор не вказаний' : 'Author not specified';

        $this->get(route('blog.show', ['blog' => $blog, 'lang' => $locale]))->assertOk()->assertSee($expected);
        $this->actingAs($this->member)->get(route('blog.admin', ['lang' => $locale]))->assertOk()->assertSee($expected);
        $this->assertNull($blog->fresh()->user_id);
    }

    #[DataProvider('interfaceLocales')]
    public function test_deleting_an_account_preserves_news_translations_and_tags_with_a_null_author(string $locale): void
    {
        app()->setLocale($locale);
        $blog = $this->news($this->member, 'Retained news');
        $blog->translations()->create(['locale' => 'en', 'title' => 'Retained English title']);
        $blog->filters()->attach($this->filter);
        $otherBlog = $this->news($this->other, 'Other retained news');
        $legacy = $this->news(null, 'Old anonymous news');
        $this->assertSame(1, (int) DB::selectOne('PRAGMA foreign_keys')->foreign_keys);

        $profile = $this->actingAs($this->member)->get('/profile')->assertOk()
            ->assertDontSee('all of its resources and data will be permanently deleted')
            ->assertDontSee('всі пов’язані з ним ресурси та дані буде видалено назавжди');
        $profile->assertSee($locale === 'uk' ? 'Ваші опубліковані новини залишаться без автора.' : 'Your published news will remain without an author.');

        $this->delete('/profile', ['password' => 'password'])->assertRedirect('/')->assertSessionHasNoErrors();
        $this->assertGuest();
        $this->assertDatabaseMissing('users', ['id' => $this->member->id]);
        $this->assertDatabaseCount('blog', 3);
        $this->assertNull($blog->fresh()->user_id);
        $this->assertSame('Retained English title', $blog->fresh()->translations->first()->title);
        $this->assertSame([$this->filter->getKey()], $blog->fresh()->filters->modelKeys());
        $this->assertSame($this->other->id, $otherBlog->fresh()->user_id);
        $this->assertNull($legacy->fresh()->user_id);
        $this->get(route('blog.show', $blog))->assertOk()->assertSee('Retained news')->assertSee('Автор не вказаний');
    }

    public function test_guests_cannot_open_the_dashboard_or_create_authored_news(): void
    {
        $this->get('/dashboard')->assertRedirectToRoute('login');
        $this->post(route('blog.store'), ['title' => 'Unauthorized', 'user_id' => $this->member->id])->assertRedirectToRoute('login');
        $this->assertDatabaseCount('blog', 0);
    }

    private function news(?User $author, string $title): Blog
    {
        $blog = new Blog(['title' => $title, 'user_id' => $author?->id, 'category_id' => $this->category->getKey()]);
        $blog->dt_created = '2026-12-09 18:00:00';
        $blog->save();

        return $blog;
    }
}
