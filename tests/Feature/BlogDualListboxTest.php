<?php

namespace Tests\Feature;

use App\Http\Controllers\BlogController;
use App\Models\Blog;
use App\Models\Filter;
use DOMDocument;
use DOMXPath;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class BlogDualListboxTest extends TestCase
{
    private Blog $blog;

    protected function setUp(): void
    {
        parent::setUp();

        // The parent guards SQLite :memory: before migrations or fixture writes.
        Schema::enableForeignKeyConstraints();
        foreach ([
            '0001_01_01_000000_create_users_table.php',
            '2026_11_27_000000_create_category_table.php',
            '2026_11_27_000001_create_blog_table.php',
            '2026_11_27_000002_create_blog_translations_table.php',
            '2026_12_01_000000_create_filter_table.php',
            '2026_12_01_000001_create_blog_filter_table.php',
        ] as $migrationFile) {
            (require database_path('migrations/'.$migrationFile))->up();
        }

        $this->blog = new Blog(['title' => 'Новина CyberZone', 'description' => 'Опис новини.', 'text' => 'Текст новини.']);
        $this->blog->blog_id = 42;
        $this->blog->save();
        foreach ([73 => 'CS2', 91 => 'Dota 2', 105 => 'Турніри'] as $id => $name) {
            $filter = new Filter(['filter_name' => $name]);
            $filter->filter_id = $id;
            $filter->save();
        }
    }

    public function test_named_get_and_post_routes_precede_the_blog_resource_routes(): void
    {
        $routes = Route::getRoutes();
        $get = $routes->getByName('blog.tags');
        $post = $routes->getByName('blog.tags.store');
        $this->assertSame('blog/{blog}/tags', $get->uri());
        $this->assertSame(['GET', 'HEAD'], $get->methods());
        $this->assertSame(['POST'], $post->methods());
        $this->assertSame(BlogController::class.'@tags', $get->getActionName());
        $this->assertSame(BlogController::class.'@tagsStore', $post->getActionName());
        $names = array_keys($routes->getRoutesByName());
        foreach (['blog.tags', 'blog.tags.store'] as $name) {
            $this->assertLessThan(array_search('blog.index', $names, true), array_search($name, $names, true));
        }

        $this->get(route('blog.create'))->assertOk();
        $this->get(route('blog.show', $this->blog))->assertOk();
    }

    public function test_tags_page_uses_the_shared_layout_csrf_and_preselected_custom_keys(): void
    {
        $this->blog->filters()->attach([73, 105]);
        $response = $this->get(route('blog.tags', $this->blog))->assertOk()->assertViewIs('blog.tags')
            ->assertViewHas('blog', fn (Blog $blog) => $blog->getKey() === 42 && $blog->relationLoaded('filters'))
            ->assertViewHas('selectedFilters', [73, 105])
            ->assertSee('method="POST" action="'.route('blog.tags.store', $this->blog).'"', false)
            ->assertSee('name="_token"', false)
            ->assertSee('name="filters[]" multiple size="10" data-blog-duallist', false)
            ->assertDontSee('data-blog-filters', false)
            ->assertSee('Made by Vsevolod Yaremich')->assertSee($this->blog->title)
            ->assertSeeInOrder(['CS2', 'Dota 2', 'Турніри']);

        $this->assertSame(['73', '105'], $this->selectedValues($response->getContent()));
        $this->get(route('blog.show', $this->blog))->assertOk()
            ->assertSee('href="'.route('blog.tags', $this->blog).'">Керувати мітками</a>', false);
    }

    public function test_store_adds_filters_without_changing_blog_content_or_translations(): void
    {
        $this->blog->translations()->create(['locale' => 'en', 'title' => 'CyberZone news']);
        $before = $this->blog->fresh()->getAttributes();
        $translations = $this->blog->translations()->get()->toArray();

        $this->post(route('blog.tags.store', $this->blog), [
            'filters' => ['73', '91'], 'title' => 'Ignored title', 'user_id' => 999,
        ])->assertRedirectToRoute('blog.show', $this->blog)->assertSessionHasNoErrors()
            ->assertSessionHas('success', 'Мітки новини збережено.');

        $this->assertEqualsCanonicalizing([73, 91], $this->blog->fresh()->filters->modelKeys());
        $this->assertSame($before, $this->blog->fresh()->getAttributes());
        $this->assertSame($translations, $this->blog->translations()->get()->toArray());
        $this->assertDatabaseCount('blog_filter', 2);
        $this->get(route('blog.show', $this->blog))->assertOk()->assertSee('Мітки новини збережено.');
    }

    public function test_store_replaces_filters_and_repeated_saving_does_not_duplicate_pairs(): void
    {
        $this->blog->filters()->attach([73, 91]);
        $other = Blog::create(['title' => 'Інша новина']);
        $other->filters()->attach(73);

        for ($attempt = 0; $attempt < 2; $attempt++) {
            $this->post(route('blog.tags.store', $this->blog), ['filters' => [105]])
                ->assertRedirectToRoute('blog.show', $this->blog)->assertSessionHasNoErrors();
            $this->assertSame([105], $this->blog->fresh()->filters->modelKeys());
            $this->assertSame([73], $other->fresh()->filters->modelKeys());
            $this->assertDatabaseCount('blog_filter', 2);
        }
    }

    #[DataProvider('emptyFilters')]
    public function test_store_clears_all_links_without_deleting_labels_news_or_other_links(array $input): void
    {
        $this->blog->filters()->attach([73, 91]);
        $other = Blog::create(['title' => 'Інша новина']);
        $other->filters()->attach(73);

        $this->post(route('blog.tags.store', $this->blog), $input)
            ->assertRedirectToRoute('blog.show', $this->blog)->assertSessionHasNoErrors();

        $this->assertTrue($this->blog->fresh()->filters->isEmpty());
        $this->assertSame([73], $other->fresh()->filters->modelKeys());
        $this->assertDatabaseCount('blog_filter', 1);
        $this->assertDatabaseCount('filter', 3);
        $this->assertDatabaseCount('blog', 2);
    }

    public static function emptyFilters(): array
    {
        return ['omitted by browser' => [[]], 'explicit empty array' => [['filters' => []]]];
    }

    #[DataProvider('invalidFilters')]
    public function test_validation_preserves_links_and_safely_renders_old_input_and_errors(mixed $filters, string $field): void
    {
        $this->blog->filters()->attach(73);
        $before = $this->blog->fresh()->getAttributes();
        $this->from(route('blog.tags', $this->blog))
            ->post(route('blog.tags.store', $this->blog), ['filters' => $filters])
            ->assertRedirectToRoute('blog.tags', $this->blog)->assertSessionHasErrors($field);

        $this->assertSame([73], $this->blog->fresh()->filters->modelKeys());
        $this->assertSame($before, $this->blog->fresh()->getAttributes());
        $this->assertDatabaseCount('blog_filter', 1);
        $this->get(route('blog.tags', $this->blog))->assertOk()
            ->assertSee('id="filters-error" role="alert"', false)
            ->assertSee('aria-invalid="true"', false);
    }

    public static function invalidFilters(): array
    {
        return [
            'scalar' => ['73', 'filters'],
            'null array' => [null, 'filters'],
            'noninteger' => [['CS2'], 'filters.0'],
            'fractional ID' => [['73.5'], 'filters.0'],
            'unknown ID' => [[999999], 'filters.0'],
            'duplicate ID' => [[73, 73], 'filters.0'],
            'integer and string duplicates' => [[73, '73'], 'filters.0'],
            'nested array' => [[[73]], 'filters.0'],
            'null ID' => [[null], 'filters.0'],
        ];
    }

    public function test_validation_redisplays_valid_submitted_selections_instead_of_existing_links(): void
    {
        $this->blog->filters()->attach(73);
        $this->from(route('blog.tags', $this->blog))->post(route('blog.tags.store', $this->blog), [
            'filters' => ['91', '105', '999999'],
        ])->assertSessionHasErrors('filters.2');

        $response = $this->get(route('blog.tags', $this->blog))->assertOk()->assertSee('Обрана мітка не існує.');
        $this->assertSame(['91', '105'], $this->selectedValues($response->getContent()));
        $this->assertSame([73], $this->blog->fresh()->filters->modelKeys());
    }

    public function test_select2_and_duallistbox_manage_the_same_blog_filter_pairs(): void
    {
        $this->put(route('blog.update', $this->blog), [
            'title' => $this->blog->title, 'filters' => [73],
        ])->assertSessionHasNoErrors();
        $tags = $this->get(route('blog.tags', $this->blog))->assertOk();
        $this->assertSame(['73'], $this->selectedValues($tags->getContent()));

        $this->post(route('blog.tags.store', $this->blog), ['filters' => [91, 105]])->assertSessionHasNoErrors();
        $edit = $this->get(route('blog.edit', $this->blog))->assertOk()->assertSee('data-blog-filters', false);
        $this->assertSame(['91', '105'], $this->selectedValues($edit->getContent()));
        $this->assertDatabaseCount('blog_filter', 2);
    }

    #[DataProvider('languages')]
    public function test_language_is_preserved_in_links_form_action_and_redirect(string $lang, string $title): void
    {
        $this->blog->translations()->create(['locale' => 'en', 'title' => 'CyberZone news']);
        $params = ['blog' => $this->blog, 'lang' => $lang];
        $this->get(route('blog.show', $params))->assertOk()
            ->assertSee('href="'.route('blog.tags', $params).'"', false);
        $this->get(route('blog.tags', $params))->assertOk()->assertSee($title)
            ->assertSee('action="'.route('blog.tags.store', $params).'"', false)
            ->assertSee('href="'.route('blog.show', $params).'"', false);
        $this->post(route('blog.tags.store', $params), ['filters' => [73]])
            ->assertRedirectToRoute('blog.show', $params)->assertSessionHasNoErrors();
        $this->get(route('blog.show', $params))->assertOk()->assertSee($title)->assertSee('CS2');
    }

    public static function languages(): array
    {
        return [['uk', 'Новина CyberZone'], ['en', 'CyberZone news']];
    }

    public function test_page_supports_an_empty_filter_catalog_and_empty_selection(): void
    {
        Filter::query()->delete();
        $this->get(route('blog.tags', $this->blog))->assertOk()->assertSee('Міток поки немає.')
            ->assertSee('href="'.route('filters.create').'"', false);
        $this->post(route('blog.tags.store', $this->blog))->assertRedirectToRoute('blog.show', $this->blog);
        $this->assertDatabaseCount('blog_filter', 0);
    }

    public function test_untrusted_blog_titles_and_filter_names_are_escaped(): void
    {
        $payload = '<script>alert("CyberZone")</script>';
        $this->blog->update(['title' => $payload]);
        Filter::findOrFail(73)->update(['filter_name' => $payload]);

        $this->get(route('blog.tags', $this->blog))->assertOk()->assertSee($payload)->assertDontSee($payload, false);
    }

    public function test_unknown_blog_returns_404_for_both_routes(): void
    {
        $this->get(route('blog.tags', 999999))->assertNotFound();
        $this->post(route('blog.tags.store', 999999), ['filters' => [73]])->assertNotFound();
    }

    private function selectedValues(string $html): array
    {
        $document = new DOMDocument;
        $previous = libxml_use_internal_errors(true);
        try {
            $document->loadHTML('<?xml encoding="UTF-8">'.$html);
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previous);
        }

        $values = [];
        foreach ((new DOMXPath($document))->query('//select[@name="filters[]"]/option[@selected]') as $option) {
            $values[] = $option->getAttribute('value');
        }

        return $values;
    }
}
