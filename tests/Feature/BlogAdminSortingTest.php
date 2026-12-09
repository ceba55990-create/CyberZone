<?php

namespace Tests\Feature;

use App\Models\Blog;
use App\Models\Category;
use App\Models\Filter;
use App\Models\User;
use App\Queries\BlogFilter;
use DOMDocument;
use DOMXPath;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class BlogAdminSortingTest extends TestCase
{
    private Category $alpha;

    private Category $zeta;

    private array $tags;

    protected function setUp(): void
    {
        parent::setUp();

        // Tests\TestCase guards SQLite :memory: before migrations or fixture writes.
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

        $this->zeta = new Category(['category_name' => 'Category Zeta']);
        $this->zeta->category_id = 73;
        $this->zeta->save();
        $this->alpha = Category::create(['category_name' => 'Category Alpha']);
        $this->tags = array_map(
            fn (string $name) => Filter::create(['filter_name' => $name]),
            ['Gaming', 'PC', 'Esports'],
        );
    }

    #[DataProvider('sortOrders')]
    public function test_each_sort_direction_orders_the_requested_field_with_id_as_tiebreaker(string $sort, array $expected): void
    {
        $this->blog('Bravo', $this->zeta, '2026-12-03 12:00:00', 2);
        $this->blog('Alpha', $this->alpha, '2026-12-01 12:00:00');
        $this->blog('Charlie', $this->alpha, '2026-12-02 12:00:00', 1);
        $this->blog('Bravo', $this->zeta, '2026-12-04 12:00:00', 1);

        $response = $this->get(route('blog.admin', ['sort' => $sort]))->assertOk()->assertViewHas('sort', $sort);
        $blogs = $response->viewData('blogs');
        $this->assertSame($expected, $blogs->modelKeys());
        $this->assertSame(4, $blogs->total());
        $this->assertSame($expected, app(BlogFilter::class)->apply(['sort' => $sort])->get()->modelKeys());
        if (str_contains($sort, 'filtersCount')) {
            $this->assertSame([1 => 2, 2 => 0, 3 => 1, 4 => 1], $blogs->getCollection()->keyBy('blog_id')->sortKeys()->pluck('filters_count', 'blog_id')->all());
            $response->assertSee('Кількість: 0')->assertSee('Кількість: 2');
        }
    }

    public static function sortOrders(): array
    {
        return [
            'title ascending' => ['title', [2, 4, 1, 3]],
            'title descending' => ['-title', [3, 4, 1, 2]],
            'category ascending' => ['categoryName', [3, 2, 4, 1]],
            'category descending' => ['-categoryName', [4, 1, 3, 2]],
            'date ascending' => ['created', [2, 3, 1, 4]],
            'date descending' => ['-created', [4, 1, 3, 2]],
            'tag count ascending' => ['filtersCount', [2, 4, 3, 1]],
            'tag count descending' => ['-filtersCount', [1, 4, 3, 2]],
        ];
    }

    #[DataProvider('sortModes')]
    public function test_equal_values_always_use_id_descending(string $sort): void
    {
        // Different dates expose accidental date ordering before the ID tiebreaker.
        foreach (['2026-12-03', '2026-12-01', '2026-12-02'] as $date) {
            $this->blog('Same title', $this->alpha, str_contains($sort, 'created') ? '2026-12-01' : $date, 2);
        }

        $response = $this->get(route('blog.admin', ['sort' => $sort]))->assertOk();
        $this->assertSame([3, 2, 1], $response->viewData('blogs')->modelKeys());
    }

    public function test_omitted_sort_preserves_date_descending_then_id_descending(): void
    {
        $this->blog('Alpha', $this->alpha, '2026-12-03');
        $this->blog('Zeta', $this->zeta, '2026-12-01');
        $this->blog('Bravo', $this->alpha, '2026-12-03');

        $response = $this->get(route('blog.admin'))->assertOk()->assertViewHas('sort', '-created');
        $this->assertSame([3, 1, 2], $response->viewData('blogs')->modelKeys());
        $this->assertSame([3, 1, 2], app(BlogFilter::class)->apply([])->get()->modelKeys());
        $xpath = $this->document($response->getContent());
        $this->assertSame('Дата ↓', trim($xpath->evaluate('string(//th[@aria-sort="descending"]/a)')));
    }

    #[DataProvider('invalidSorts')]
    public function test_unknown_or_malformed_sort_falls_back_safely(mixed $sort): void
    {
        $this->blog('Alpha', $this->alpha, '2026-12-03');
        $this->blog('Zeta', $this->zeta, '2026-12-01');
        $this->blog('Bravo', $this->alpha, '2026-12-03');

        $response = $this->get(route('blog.admin', ['sort' => $sort]))->assertOk()->assertViewHas('sort', '-created');
        $this->assertSame([3, 1, 2], $response->viewData('blogs')->modelKeys());
        $this->assertSame([3, 1, 2], app(BlogFilter::class)->apply(['sort' => $sort])->get()->modelKeys());
        $xpath = $this->document($response->getContent());
        $this->assertSame('-created', $xpath->evaluate('string(//form[@class="blog-admin-filters"]//input[@name="sort"]/@value)'));
        $this->assertDatabaseCount('blog', 3);
    }

    public static function invalidSorts(): array
    {
        return [
            'unknown field' => ['unknown'],
            'qualified column' => ['blog.title'],
            'aggregate alias' => ['filters_count'],
            'wrong case' => ['Title'],
            'double minus' => ['--title'],
            'plus direction' => ['+title'],
            'empty' => [''],
            'number' => [123],
            'array' => [['title']],
            'nested array' => [['field' => ['title']]],
            'long string' => [str_repeat('title', 1000)],
            'SQL statement' => ['title; DROP TABLE blog; --'],
            'SQL expression' => ['(SELECT count(*) FROM users)'],
            'SQL direction' => ['title desc, blog.blog_id'],
            'HTML' => ['<script>alert("sort")</script>'],
        ];
    }

    #[DataProvider('sortModes')]
    public function test_headers_toggle_direction_keep_query_parameters_and_reset_page(string $sort): void
    {
        $query = [
            'sort' => $sort, 'title' => 'News', 'categoryName' => 'Category',
            'category_id' => $this->alpha->getKey(), 'filter_id' => $this->tags[0]->getKey(),
            'lang' => 'en', 'page' => 2, 'source' => 'club', 'topics' => ['pc', 'games'],
        ];
        $response = $this->get(route('blog.admin', $query))->assertOk();
        $xpath = $this->document($response->getContent());
        $this->assertSame(4, $xpath->query('//table/thead//th/a')->length);
        $this->assertSame(1, $xpath->query('//th[@aria-sort]')->length);
        $descending = str_starts_with($sort, '-');
        $this->assertSame($descending ? 'descending' : 'ascending', $xpath->evaluate('string(//th[@aria-sort]/@aria-sort)'));
        $this->assertSame($descending ? '↓' : '↑', $xpath->evaluate('string(//th[@aria-sort]//span[@aria-hidden="true"])'));

        foreach (['title', 'categoryName', 'filtersCount', 'created'] as $index => $field) {
            $url = $xpath->evaluate('string((//table/thead//th/a)['.($index + 1).']/@href)');
            $expected = array_replace($query, ['sort' => $sort === $field ? '-'.$field : $field]);
            unset($expected['page']);
            $this->assertEquals($expected, $this->query($url));
            $this->assertSame('/blog/admin', parse_url($url, PHP_URL_PATH));
            if ($field === ltrim($sort, '-')) {
                $this->get($url)->assertOk()->assertViewHas('sort', $expected['sort']);
            }
        }
        $this->assertSame($sort, $xpath->evaluate('string(//form[@class="blog-admin-filters"]//input[@name="sort"]/@value)'));
        $this->assertSame(0, $xpath->query('//form[@class="blog-admin-filters"]//input[@name="page"]')->length);
        $this->assertSame('Сортувати за кількістю тегів', $xpath->evaluate('string((//table/thead//th/a)[3]/@title)'));
    }

    #[DataProvider('paginationOrders')]
    public function test_sorting_combines_with_all_filters_pagination_and_english_without_duplicates(string $sort, array $expected): void
    {
        $author = User::factory()->create();
        for ($number = 1; $number <= 12; $number++) {
            $blog = $this->blog(sprintf('News %02d', $number), $this->alpha, sprintf('2026-12-%02d', 13 - $number), $number % 3 + 1);
            $blog->update(['user_id' => $author->getKey()]);
            $blog->translations()->create(['locale' => 'en', 'title' => 'English news '.$number]);
            $blog->translations()->create(['locale' => 'fr', 'title' => 'French news '.$number]);
        }
        $this->blog('Other title', $this->alpha, '2026-12-04', 3);
        $this->blog('News other category', $this->zeta, '2026-12-04', 3);
        $this->blog('News untagged', $this->alpha, '2026-12-04');
        $query = [
            'sort' => $sort, 'title' => 'News', 'categoryName' => 'Alpha',
            'category_id' => $this->alpha->getKey(), 'filter_id' => $this->tags[0]->getKey(),
            'lang' => 'en', 'source' => 'club', 'topics' => ['pc', 'games'],
        ];

        $first = $this->get(route('blog.admin', $query))->assertOk();
        $blogs = $first->viewData('blogs');
        $this->assertSame(12, $blogs->total());
        $this->assertSame(10, $blogs->perPage());
        $this->assertSame(array_slice($expected, 0, 10), $blogs->modelKeys());
        $xpath = $this->document($first->getContent());
        $next = $xpath->evaluate('string(//nav[@class="blog-pagination"]//a[@rel="next"]/@href)');
        $this->assertEquals($query + ['page' => '2'], $this->query($next));
        $second = $this->get($next)->assertOk();
        $this->assertSame(array_slice($expected, 10), $second->viewData('blogs')->modelKeys());
        $this->assertCount(12, array_unique(array_merge($blogs->modelKeys(), $second->viewData('blogs')->modelKeys())));
        $previous = $this->document($second->getContent())->evaluate('string(//nav[@class="blog-pagination"]//a[@rel="prev"]/@href)');
        $this->assertEquals($query + ['page' => '1'], $this->query($previous));

        foreach ($blogs as $record) {
            foreach (['category', 'filters', 'author', 'translations'] as $relation) {
                $this->assertTrue($record->relationLoaded($relation));
            }
            $this->assertSame($this->alpha->getKey(), $record->category_id);
            $this->assertSame($author->getKey(), $record->author->getKey());
            $this->assertCount(1, $record->translations);
            $this->assertSame('en', $record->translations->first()->locale);
            $first->assertSee('English news '.$record->getKey());
            if (str_contains($sort, 'filtersCount')) {
                // Count all tags, even though the list is filtered by a single tag.
                $this->assertSame($record->getKey() % 3 + 1, $record->filters_count);
            }
        }
        foreach (['uk', 'en'] as $locale) {
            $switch = $xpath->evaluate('string(//p[@class="blog-language-switch"]/a[@hreflang="'.$locale.'"]/@href)');
            $this->assertEquals(array_replace($query, ['lang' => $locale]), $this->query($switch));
        }
        $this->assertSame('Теги: сортувати за кількістю', $xpath->evaluate('string((//table/thead//th/a)[3]/@aria-label)'));
        $this->assertGreaterThan(0, $xpath->query('//table/tbody//span[@class="blog-admin-tag"]')->length);
    }

    public static function paginationOrders(): array
    {
        return [
            'title ascending' => ['title', range(1, 12)],
            'title descending' => ['-title', range(12, 1)],
            'category ascending with ties' => ['categoryName', range(12, 1)],
            'category descending with ties' => ['-categoryName', range(12, 1)],
            'date ascending' => ['created', range(12, 1)],
            'date descending' => ['-created', range(1, 12)],
            'tag count ascending with ties' => ['filtersCount', [12, 9, 6, 3, 10, 7, 4, 1, 11, 8, 5, 2]],
            'tag count descending with ties' => ['-filtersCount', [11, 8, 5, 2, 10, 7, 4, 1, 12, 9, 6, 3]],
        ];
    }

    #[DataProvider('relatedSorts')]
    public function test_related_sorting_keeps_uncategorized_and_untagged_news(string $sort): void
    {
        $orphan = $this->blog('Uncategorized');
        $blog = $this->blog('Tagged', $this->alpha, '2026-12-04', 3);
        $response = $this->get(route('blog.admin', ['sort' => $sort]))->assertOk()
            ->assertSee('Без категорії')->assertSee('Без тегів')->assertSee('Gaming')->assertSee('PC')->assertSee('Esports');
        $blogs = $response->viewData('blogs');
        $this->assertEqualsCanonicalizing([$orphan->getKey(), $blog->getKey()], $blogs->modelKeys());
        $this->assertSame(2, $blogs->total());
        foreach ([$orphan, $blog] as $expected) {
            $record = $blogs->firstWhere('blog_id', $expected->getKey());
            $attributes = $record->getAttributes();
            unset($attributes['filters_count']);
            $this->assertSame($expected->fresh()->getAttributes(), $attributes);
        }
    }

    public static function relatedSorts(): array
    {
        return [['categoryName'], ['-categoryName'], ['filtersCount'], ['-filtersCount']];
    }

    public static function sortModes(): array
    {
        return array_map(fn (array $case) => [$case[0]], self::sortOrders());
    }

    public function test_search_form_keeps_sort_and_reset_clears_it_with_filters(): void
    {
        $this->blog('News', $this->alpha, '2026-12-04', 1);
        $response = $this->get(route('blog.admin', ['sort' => '-filtersCount', 'title' => 'News', 'lang' => 'en', 'page' => 2]))->assertOk();
        $xpath = $this->document($response->getContent());
        $query = [];
        foreach ($xpath->query('//form[@class="blog-admin-filters"]//input[@name]') as $input) {
            $query[$input->getAttribute('name')] = $input->getAttribute('value');
        }
        $result = $this->get(route('blog.admin', $query))->assertOk()->assertViewHas('sort', '-filtersCount');
        $this->assertSame(1, $result->viewData('blogs')->currentPage());
        $this->assertSame(1, $result->viewData('blogs')->total());
        $reset = $xpath->evaluate('string(//form[@class="blog-admin-filters"]//a/@href)');
        $this->assertSame(['lang' => 'en'], $this->query($reset));
        $this->get($reset)->assertOk()->assertViewHas('sort', '-created')->assertViewHas('input', []);
    }

    public function test_sort_alone_does_not_turn_an_empty_catalog_into_a_filtered_empty_state(): void
    {
        $this->get(route('blog.admin', ['sort' => 'filtersCount']))->assertOk()
            ->assertSee('Новин поки немає.')->assertDontSee('За заданими умовами новин не знайдено.');
    }

    public function test_admin_sort_does_not_change_the_public_list_order_or_tag_filter(): void
    {
        $first = $this->blog('Alpha', $this->alpha, '2026-12-04', 1);
        $second = $this->blog('Zeta', $this->zeta, '2026-12-01', 2);
        $this->blog('Other tag', $this->alpha, '2026-12-04');
        $response = $this->get(route('blog.index', ['sort' => '-title', 'filter' => $this->tags[0]->getKey(), 'lang' => 'en']))->assertOk();
        $this->assertSame([$first->getKey(), $second->getKey()], $response->viewData('blogs')->modelKeys());
        $this->assertSame(6, $response->viewData('blogs')->perPage());
    }

    private function blog(string $title, ?Category $category = null, string $date = '2026-12-04', int $tagCount = 0): Blog
    {
        $blog = new Blog(['title' => $title, 'category_id' => $category?->getKey()]);
        $blog->dt_created = $date;
        $blog->save();
        $blog->filters()->sync(array_map(fn (Filter $tag) => $tag->getKey(), array_slice($this->tags, 0, $tagCount)));

        return $blog;
    }

    private function query(string $url): array
    {
        parse_str(parse_url($url, PHP_URL_QUERY) ?? '', $query);

        return $query;
    }

    private function document(string $html): DOMXPath
    {
        $document = new DOMDocument;
        $previous = libxml_use_internal_errors(true);
        try {
            $document->loadHTML('<?xml encoding="UTF-8">'.$html);
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previous);
        }

        return new DOMXPath($document);
    }
}
