<?php

namespace Tests\Feature;

use App\Models\Blog;
use App\Models\Category;
use App\Models\Filter;
use App\Models\User;
use DOMDocument;
use DOMXPath;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\BlogAdminTestCase;

class BlogTagFilteringTest extends BlogAdminTestCase
{
    private Category $category;

    private User $author;

    protected function setUp(): void
    {
        parent::setUp();

        // The parent guards SQLite :memory: before migrations or fixture writes.
        foreach ([
            '2026_11_27_000000_create_category_table.php',
            '2026_11_27_000001_create_blog_table.php',
            '2026_11_27_000002_create_blog_translations_table.php',
            '2026_12_01_000000_create_filter_table.php',
            '2026_12_01_000001_create_blog_filter_table.php',
        ] as $migrationFile) {
            (require database_path('migrations/'.$migrationFile))->up();
        }

        $this->category = Category::create(['category_name' => 'Новини']);
        $this->author = User::factory()->create(['name' => 'Автор CyberZone']);
        foreach ([73 => 'CS2', 91 => 'Dota 2', 105 => 'Події'] as $id => $name) {
            $filter = new Filter(['filter_name' => $name]);
            $filter->filter_id = $id;
            $filter->save();
        }
    }

    public function test_filter_returns_only_related_news_once_and_keeps_date_and_id_order(): void
    {
        $older = $this->blog(42, [73], '2026-11-01 12:00:00');
        $first = $this->blog(84, [73, 91], '2026-11-10 12:00:00');
        $second = $this->blog(126, [73], '2026-11-10 12:00:00');
        $otherTag = $this->blog(168, [91], '2026-11-20 12:00:00');
        $untagged = $this->blog(210, [], '2026-11-21 12:00:00');

        $response = $this->get(route('blog.index', ['filter' => 73]))->assertOk()
            ->assertViewHas('filterId', 73)
            ->assertViewHas('activeFilter', fn (Filter $filter) => $filter->getKey() === 73)
            ->assertSeeInOrder([$second->title, $first->title, $older->title])
            ->assertDontSee($otherTag->title)->assertDontSee($untagged->title);

        $this->assertSame([126, 84, 42], $response->viewData('blogs')->getCollection()->modelKeys());
        $this->assertSame(3, $response->viewData('blogs')->total());
        $this->assertSame(6, $response->viewData('blogs')->perPage());

        $other = $this->get(route('blog.index', ['filter' => 91]))->assertOk();
        $this->assertSame([168, 84], $other->viewData('blogs')->getCollection()->modelKeys());
    }

    #[DataProvider('noFilterQueries')]
    public function test_missing_or_empty_filter_shows_all_news_including_untagged_news(string $query): void
    {
        $this->blog(42, [73]);
        $this->blog(84, [91]);
        $this->blog(126);

        $response = $this->get(route('blog.index').$query)->assertOk()->assertViewHas('filterId', null);
        $this->assertSame([126, 84, 42], $response->viewData('blogs')->getCollection()->modelKeys());
        $xpath = $this->document($response->getContent());
        $this->assertSame('Усі новини', $xpath->evaluate('string(//nav[@class="blog-filter-panel"]//a[@aria-current="true"])'));
    }

    public static function noFilterQueries(): array
    {
        return ['omitted' => [''], 'empty' => ['?filter='], 'whitespace' => ['?filter=%20%20']];
    }

    public function test_panel_marks_only_the_active_filter_and_filter_changes_reset_pagination(): void
    {
        $this->blog(42, [73]);
        $response = $this->get(route('blog.index', [
            'filter' => 73, 'lang' => 'en', 'page' => 2, 'source' => 'club',
        ]))->assertOk();
        $xpath = $this->document($response->getContent());
        $this->assertSame(1, $xpath->query('//nav[@class="blog-filter-panel"]//a[@aria-current="true"]')->length);
        $this->assertSame('CS2', $xpath->evaluate('string(//nav[@class="blog-filter-panel"]//a[@aria-current="true"])'));

        foreach ($xpath->query('//nav[@class="blog-filter-panel"]//a') as $link) {
            $query = $this->query($link->getAttribute('href'));
            $this->assertSame('en', $query['lang']);
            $this->assertSame('club', $query['source']);
            $this->assertArrayNotHasKey('page', $query);
            if ($link->textContent === 'Усі новини') {
                $this->assertArrayNotHasKey('filter', $query);
            } else {
                $this->assertContains($query['filter'], ['73', '91', '105']);
            }
        }
    }

    public function test_unused_filter_has_a_clear_empty_state_and_a_link_to_all_news_in_the_same_language(): void
    {
        $unrelated = $this->blog(42, [73]);
        $response = $this->get(route('blog.index', ['filter' => 105, 'lang' => 'en']))->assertOk()
            ->assertSee('За міткою «Події» новин поки немає.')
            ->assertSee('Оберіть іншу мітку або перегляньте всі новини.')
            ->assertDontSee($unrelated->title);
        $this->assertSame(0, $response->viewData('blogs')->total());
        $this->assertSame(route('blog.index', ['lang' => 'en']), $this->document($response->getContent())->evaluate(
            'string(//div[@class="blog-empty-state"]//a/@href)',
        ));
    }

    public function test_out_of_range_filtered_page_links_to_the_first_page_of_the_same_filter(): void
    {
        $this->blog(42, [73]);
        $response = $this->get(route('blog.index', ['filter' => 73, 'page' => 99, 'lang' => 'en']))->assertOk()
            ->assertSee('На цій сторінці новин немає.')->assertSee('До першої сторінки результатів');
        $url = $this->document($response->getContent())->evaluate('string(//div[@class="blog-empty-state"]//a[1]/@href)');
        $this->assertSame(['filter' => '73', 'lang' => 'en'], $this->query($url));
    }

    public function test_empty_news_catalog_keeps_the_all_news_option_and_existing_empty_message(): void
    {
        $this->get(route('blog.index'))->assertOk()->assertSee('Усі новини')->assertSee('Новин поки немає.');
        Filter::query()->delete();
        $response = $this->get(route('blog.index'))->assertOk()->assertSee('Новин поки немає.');
        $this->assertSame(1, $this->document($response->getContent())->query('//nav[@class="blog-filter-panel"]//a')->length);
    }

    #[DataProvider('invalidFilters')]
    public function test_invalid_filter_parameters_return_validation_errors(mixed $filter): void
    {
        $this->blog(42, [73]);
        $this->getJson(route('blog.index', ['filter' => $filter]))->assertUnprocessable()
            ->assertJsonValidationErrors('filter');
        $this->assertDatabaseCount('blog', 1);
        $this->assertDatabaseCount('blog_filter', 1);
    }

    public static function invalidFilters(): array
    {
        return [
            'text' => ['CS2'],
            'fractional' => ['73.5'],
            'negative' => [-1],
            'zero absent from catalog' => [0],
            'nonexistent ID' => [999999],
            'array' => [[73]],
            'nested array' => [[[73]]],
            'integer overflow' => ['99999999999999999999999'],
            'SQL fragment' => ['73 OR 1=1'],
        ];
    }

    public function test_invalid_html_request_redirects_back_and_shows_a_validation_message(): void
    {
        $this->from(route('blog.index'))->get(route('blog.index', ['filter' => 999999]))
            ->assertRedirectToRoute('blog.index')->assertSessionHasErrors('filter');
        $this->get(route('blog.index'))->assertOk()->assertSee('Обрана мітка не існує.')
            ->assertSee('class="blog-filter-error" role="alert"', false);
    }

    public function test_filtered_pagination_keeps_six_news_per_page_filter_language_and_sort_order(): void
    {
        for ($number = 1; $number <= 8; $number++) {
            $blog = $this->blog(100 + $number, [73]);
            $blog->translations()->create(['locale' => 'en', 'title' => 'English news '.$number]);
        }
        $unrelated = $this->blog(200, [91], '2026-11-30 12:00:00');
        $response = $this->get(route('blog.index', ['filter' => 73, 'lang' => 'en']))->assertOk()
            ->assertViewHas('blogs', fn (LengthAwarePaginator $blogs) => $blogs->total() === 8 && $blogs->perPage() === 6)
            ->assertSee('English news 8')->assertDontSee('English news 2')->assertDontSee($unrelated->title);
        $this->assertSame([108, 107, 106, 105, 104, 103], $response->viewData('blogs')->getCollection()->modelKeys());
        $next = $this->document($response->getContent())->evaluate('string(//nav[@class="blog-pagination"]//a[@rel="next"]/@href)');
        $this->assertEquals(['filter' => '73', 'lang' => 'en', 'page' => '2'], $this->query($next));

        $second = $this->get($next)->assertOk()->assertSeeInOrder(['English news 2', 'English news 1']);
        $this->assertSame([102, 101], $second->viewData('blogs')->getCollection()->modelKeys());
        $previous = $this->document($second->getContent())->evaluate('string(//nav[@class="blog-pagination"]//a[@rel="prev"]/@href)');
        $this->assertEquals(['filter' => '73', 'lang' => 'en', 'page' => '1'], $this->query($previous));
    }

    public function test_language_switches_and_news_links_preserve_the_active_filter(): void
    {
        $blog = $this->blog(42, [73]);
        $blog->translations()->create(['locale' => 'en', 'title' => 'CyberZone English news']);

        foreach (['uk' => $blog->title, 'en' => 'CyberZone English news'] as $lang => $title) {
            $response = $this->get(route('blog.index', ['filter' => 73, 'lang' => $lang]))->assertOk()->assertSee($title);
            $xpath = $this->document($response->getContent());
            foreach ($xpath->query('//p[@class="blog-language-switch"]/a') as $link) {
                $query = $this->query($link->getAttribute('href'));
                $this->assertSame('73', $query['filter']);
                $this->assertSame($link->getAttribute('lang'), $query['lang']);
            }
            $url = $xpath->evaluate('string(//article[@class="blog-card"]/h2/a/@href)');
            $this->assertSame(['filter' => '73', 'lang' => $lang], $this->query($url));
            $show = $this->get($url)->assertOk()->assertSee($title);
            $this->assertSame(route('blog.index', ['filter' => 73, 'lang' => $lang]), $this->document($show->getContent())->evaluate(
                'string(//a[text()="До списку новин"]/@href)',
            ));
        }
    }

    public function test_eager_loading_query_count_does_not_grow_with_the_number_of_cards(): void
    {
        $this->blog(42, [73]);
        // Exclude first-use authorization loading from both list measurements.
        $this->get(route('blog.index', ['filter' => 73, 'lang' => 'en']))->assertOk();
        DB::enableQueryLog();
        try {
            DB::flushQueryLog();
            $this->get(route('blog.index', ['filter' => 73, 'lang' => 'en']))->assertOk();
            $singleCount = $this->selectQueryCount();

            for ($id = 43; $id <= 47; $id++) {
                $this->blog($id, [73]);
            }
            DB::flushQueryLog();
            $response = $this->get(route('blog.index', ['filter' => 73, 'lang' => 'en']))->assertOk();
            $this->assertSame($singleCount, $this->selectQueryCount());
            $this->assertCount(6, $response->viewData('blogs'));
            foreach ($response->viewData('blogs') as $blog) {
                foreach (['category', 'author', 'translations'] as $relation) {
                    $this->assertTrue($blog->relationLoaded($relation));
                }
            }
        } finally {
            DB::disableQueryLog();
        }
    }

    public function test_admin_list_is_not_filtered_by_the_public_filter_parameter(): void
    {
        $this->blog(42, [73]);
        $this->blog(84, [91]);
        $response = $this->get(route('blog.admin', ['filter' => 73]))->assertOk();
        $this->assertSame([84, 42], $response->viewData('blogs')->getCollection()->modelKeys());
    }

    public function test_filter_names_are_escaped_in_the_panel_and_empty_state(): void
    {
        $payload = '<script>alert("CyberZone")</script>';
        Filter::findOrFail(105)->update(['filter_name' => $payload]);
        $this->get(route('blog.index', ['filter' => 105]))->assertOk()->assertSee($payload)->assertDontSee($payload, false);
    }

    private function blog(int $id, array $filters = [], string $createdAt = '2026-11-10 12:00:00'): Blog
    {
        $blog = new Blog([
            'title' => 'Новина '.$id, 'description' => 'Короткий опис новини '.$id,
            'category_id' => $this->category->getKey(), 'user_id' => $this->author->getKey(),
        ]);
        $blog->blog_id = $id;
        $blog->dt_created = Carbon::parse($createdAt);
        $blog->save();
        $blog->filters()->sync($filters);

        return $blog;
    }

    private function selectQueryCount(): int
    {
        return collect(DB::getQueryLog())->filter(fn (array $query) => str_starts_with(strtolower($query['query']), 'select'))->count();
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
            libxml_use_internal_errors($previous);
            libxml_clear_errors();
        }

        return new DOMXPath($document);
    }
}
