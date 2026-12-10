<?php

namespace Tests\Feature;

use App\Models\Blog;
use App\Models\Category;
use App\Models\Filter;
use App\Models\User;
use App\Queries\BlogFilter;
use DOMDocument;
use DOMXPath;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\BlogAdminTestCase;

class BlogAdminFilteringTest extends BlogAdminTestCase
{
    private Category $hardware;

    private Category $events;

    private Filter $gaming;

    private Filter $pc;

    protected function setUp(): void
    {
        parent::setUp();

        // Tests\TestCase guards SQLite :memory: before migrations or fixture writes.
        foreach ([
            '2026_11_27_000000_create_category_table.php',
            '2026_11_27_000001_create_blog_table.php',
            '2026_11_27_000002_create_blog_translations_table.php',
            '2026_12_01_000000_create_filter_table.php',
            '2026_12_01_000001_create_blog_filter_table.php',
        ] as $migrationFile) {
            (require database_path('migrations/'.$migrationFile))->up();
        }

        $this->hardware = new Category(['category_name' => 'Ігрове обладнання']);
        $this->hardware->category_id = 73;
        $this->hardware->save();
        $this->events = Category::create(['category_name' => 'Події клубу']);
        $this->gaming = Filter::create(['filter_name' => 'Gaming']);
        $this->pc = Filter::create(['filter_name' => 'PC']);
    }

    public function test_title_search_uses_a_partial_match(): void
    {
        $match = $this->blog('Новий турнір CyberZone');
        $this->blog('Оновлення обладнання');

        $response = $this->get(route('blog.admin', ['title' => 'турнір']))->assertOk();

        $this->assertSame([$match->getKey()], $response->viewData('blogs')->modelKeys());
    }

    public function test_category_name_search_uses_a_partial_match_in_the_related_table(): void
    {
        $match = $this->blog('Оновлення ПК', $this->hardware);
        $this->blog('Турнір', $this->events);
        $this->blog('Ігрове обладнання без категорії');

        $response = $this->get(route('blog.admin', ['categoryName' => 'обладнан']))->assertOk();

        $this->assertSame([$match->getKey()], $response->viewData('blogs')->modelKeys());
    }

    public function test_category_id_filters_only_the_requested_category(): void
    {
        $match = $this->blog('Оновлення', $this->hardware);
        $this->blog('Турнір', $this->events);
        $this->blog('Без категорії');

        $response = $this->get(route('blog.admin', ['category_id' => $this->hardware->getKey()]))->assertOk();

        $this->assertSame([$match->getKey()], $response->viewData('blogs')->modelKeys());
    }

    public function test_tag_filter_returns_each_matching_blog_once_and_shows_all_its_tags(): void
    {
        $first = $this->blog('Оновлення', $this->hardware, [$this->gaming, $this->pc]);
        $second = $this->blog('Турнір', null, [$this->gaming]);
        $this->blog('Інша мітка', $this->hardware, [$this->pc]);
        $this->blog('Без тегів');

        $response = $this->get(route('blog.admin', ['filter_id' => $this->gaming->getKey()]))->assertOk();
        $blogs = $response->viewData('blogs');
        $this->assertSame([$second->getKey(), $first->getKey()], $blogs->modelKeys());
        $this->assertSame(2, $blogs->total());
        $this->assertEqualsCanonicalizing(
            [$this->gaming->getKey(), $this->pc->getKey()],
            $blogs->firstWhere('blog_id', $first->getKey())->filters->modelKeys(),
        );
        $xpath = $this->document($response->getContent());
        $this->assertSame(2, $xpath->query('//table/tbody/tr')->length);
        $this->assertSame(3, $xpath->query('//table//span[@class="blog-admin-tag"]')->length);
    }

    public function test_all_conditions_are_combined_with_and(): void
    {
        $match = $this->blog('Новий турнір', $this->hardware, [$this->gaming]);
        $this->blog('Старий турнір', $this->hardware, [$this->gaming]);
        $this->blog('Новий турнір', $this->events, [$this->gaming]);
        $this->blog('Новий турнір', $this->hardware, [$this->pc]);

        $input = [
            'title' => 'Новий', 'categoryName' => 'обладнання',
            'category_id' => $this->hardware->getKey(), 'filter_id' => $this->gaming->getKey(),
        ];
        $response = $this->get(route('blog.admin', $input))->assertOk();
        $this->assertSame([$match->getKey()], $response->viewData('blogs')->modelKeys());

        $response = $this->get(route('blog.admin', array_replace($input, ['category_id' => $this->events->getKey()])))
            ->assertOk()->assertSee('За заданими умовами новин не знайдено.');
        $this->assertSame(0, $response->viewData('blogs')->total());
    }

    public function test_unfiltered_list_preserves_uncategorized_and_untagged_news_and_blog_attributes(): void
    {
        $categorized = $this->blog('З категорією', $this->hardware, [$this->gaming, $this->pc]);
        $orphan = $this->blog('Без категорії');
        $response = $this->get(route('blog.admin'))->assertOk()->assertSee('Без категорії')->assertSee('Без тегів');
        $blogs = $response->viewData('blogs');

        $this->assertSame([$orphan->getKey(), $categorized->getKey()], $blogs->modelKeys());
        $this->assertSame(2, $blogs->total());
        foreach ([$categorized, $orphan] as $expected) {
            $this->assertSame($expected->fresh()->getAttributes(), $blogs->firstWhere('blog_id', $expected->getKey())->getAttributes());
        }
    }

    public function test_query_builder_can_be_used_directly_and_eager_loads_category_and_tags(): void
    {
        $blog = $this->blog('Новина', $this->hardware, [$this->gaming, $this->pc]);
        $this->blog('Інша новина');
        $result = app(BlogFilter::class)->apply(['filter_id' => $this->pc->getKey()])->firstOrFail();

        $this->assertSame($blog->getKey(), $result->getKey());
        $this->assertTrue($result->relationLoaded('category'));
        $this->assertTrue($result->relationLoaded('filters'));
        $this->assertCount(2, $result->filters);
    }

    public function test_filtered_pagination_keeps_ten_rows_all_filters_language_and_continuous_numbering(): void
    {
        for ($number = 1; $number <= 12; $number++) {
            $blog = $this->blog('Новий турнір '.$number, $this->hardware, [$this->gaming, $this->pc]);
            $blog->translations()->create(['locale' => 'en', 'title' => 'English tournament '.$number]);
        }
        $this->blog('Новий турнір іншої категорії', $this->events, [$this->gaming]);
        $query = [
            'title' => 'Новий', 'categoryName' => 'обладнання',
            'category_id' => $this->hardware->getKey(), 'filter_id' => $this->gaming->getKey(), 'lang' => 'en',
        ];
        $response = $this->get(route('blog.admin', $query))->assertOk()->assertSee('English tournament 12');
        $paginator = $response->viewData('blogs');
        $this->assertSame(12, $paginator->total());
        $this->assertSame(10, $paginator->perPage());
        $this->assertCount(10, $paginator);

        $xpath = $this->document($response->getContent());
        $next = $xpath->evaluate('string(//nav[@class="blog-pagination"]//a[@rel="next"]/@href)');
        $this->assertEquals($query + ['page' => '2'], $this->query($next));
        $second = $this->get($next)->assertOk()->assertSee('English tournament 2')->assertSee('English tournament 1');
        $this->assertCount(2, $second->viewData('blogs'));
        $this->assertEmpty(array_intersect($paginator->modelKeys(), $second->viewData('blogs')->modelKeys()));
        $secondXpath = $this->document($second->getContent());
        $this->assertSame('11', $secondXpath->evaluate('string(//table/tbody/tr[1]/td[1])'));
        $previous = $secondXpath->evaluate('string(//nav[@class="blog-pagination"]//a[@rel="prev"]/@href)');
        $this->assertEquals($query + ['page' => '1'], $this->query($previous));

        foreach (['uk', 'en'] as $locale) {
            $switch = $xpath->evaluate('string(//p[@class="blog-language-switch"]/a[@hreflang="'.$locale.'"]/@href)');
            $this->assertEquals(array_replace($query, ['lang' => $locale]), $this->query($switch));
        }
        $show = $xpath->evaluate('string(//table//a[normalize-space()="Переглянути"]/@href)');
        $this->assertEquals($query, $this->query($show));
        $this->get($show)->assertOk()->assertSee('English tournament 12');
    }

    public function test_form_prefills_filters_and_reset_clears_filters_and_page_while_preserving_language(): void
    {
        $query = [
            'title' => 'ПК "A&B"', 'categoryName' => 'обладнання',
            'category_id' => $this->hardware->getKey(), 'filter_id' => $this->gaming->getKey(),
            'lang' => 'en', 'page' => 2,
        ];
        $response = $this->get(route('blog.admin', $query))->assertOk();
        $xpath = $this->document($response->getContent());
        $form = '//form[@class="blog-admin-filters"]';
        $this->assertSame('GET', $xpath->evaluate('string('.$form.'/@method)'));
        $this->assertSame(route('blog.admin'), $xpath->evaluate('string('.$form.'/@action)'));
        foreach (['title', 'categoryName', 'lang'] as $field) {
            $this->assertSame($query[$field], $xpath->evaluate('string('.$form.'//input[@name="'.$field.'"]/@value)'));
        }
        foreach (['category_id', 'filter_id'] as $field) {
            $this->assertSame((string) $query[$field], $xpath->evaluate('string('.$form.'//select[@name="'.$field.'"]/option[@selected]/@value)'));
        }
        $this->assertSame(0, $xpath->query($form.'//input[@name="page"]')->length);
        $reset = $xpath->evaluate('string('.$form.'//a[normalize-space()="Скинути"]/@href)');
        $this->assertSame(route('blog.admin', ['lang' => 'en']), $reset);
        $this->get($reset)->assertOk()->assertViewHas('input', [])->assertViewHas('lang', 'en');
    }

    public function test_blank_filters_do_not_restrict_results_and_zero_is_a_valid_search_string(): void
    {
        $zeroCategory = Category::create(['category_name' => '0']);
        $match = $this->blog('0', $zeroCategory);
        $this->blog('Інша новина');
        $response = $this->get(route('blog.admin', [
            'title' => '  ', 'categoryName' => '', 'category_id' => '', 'filter_id' => '',
        ]))->assertOk();
        $this->assertSame(2, $response->viewData('blogs')->total());

        foreach (['title', 'categoryName'] as $field) {
            $response = $this->get(route('blog.admin', [$field => '0']))->assertOk();
            $this->assertSame([$match->getKey()], $response->viewData('blogs')->modelKeys());
        }
    }

    public function test_empty_and_out_of_range_results_have_clear_messages(): void
    {
        $this->get(route('blog.admin'))->assertOk()->assertSee('Новин поки немає.');
        $this->blog('Турнір', $this->events);
        $this->get(route('blog.admin', ['title' => 'Немає збігів']))->assertOk()
            ->assertSee('За заданими умовами новин не знайдено.');
        $response = $this->get(route('blog.admin', ['title' => 'Турнір', 'page' => 99, 'lang' => 'en']))
            ->assertOk()->assertSee('На цій сторінці новин немає.');
        $url = $this->document($response->getContent())->evaluate('string(//td[@role="status"]/a/@href)');
        $this->assertEquals(['title' => 'Турнір', 'lang' => 'en'], $this->query($url));
        $this->get($url)->assertOk()->assertSee('Турнір');
    }

    #[DataProvider('invalidInputs')]
    public function test_invalid_filters_are_rejected_without_changing_data(string $field, mixed $value): void
    {
        $this->blog('Новина', $this->hardware, [$this->gaming]);
        $this->getJson(route('blog.admin', [$field => $value]))->assertUnprocessable()->assertJsonValidationErrors($field);
        $this->assertDatabaseCount('blog', 1);
        $this->assertDatabaseCount('blog_filter', 1);
    }

    public static function invalidInputs(): array
    {
        $cases = [
            'title array' => ['title', ['Новина']],
            'title too long' => ['title', str_repeat('Ї', 201)],
            'category name array' => ['categoryName', ['Категорія']],
            'category name too long' => ['categoryName', str_repeat('Ї', 101)],
        ];
        foreach (['category_id', 'filter_id'] as $field) {
            foreach (['text', '1.5', -1, 0, 999999, [1], [[1]], '99999999999999999999999', '1 OR 1=1'] as $index => $value) {
                $cases[$field.' invalid '.$index] = [$field, $value];
            }
        }

        return $cases;
    }

    public function test_html_validation_redirect_displays_a_readable_error(): void
    {
        $this->from(route('blog.admin', ['lang' => 'en']))
            ->get(route('blog.admin', ['filter_id' => 999999, 'lang' => 'en']))
            ->assertRedirectToRoute('blog.admin', ['lang' => 'en'])->assertSessionHasErrors('filter_id');
        $this->get(route('blog.admin', ['lang' => 'en']))->assertOk()->assertSee('Обраний тег не існує.');
    }

    public function test_search_values_are_bound_and_untrusted_form_and_tag_content_is_escaped(): void
    {
        $payload = '<script>alert("tag")</script>';
        $this->gaming->update(['filter_name' => $payload]);
        $blog = $this->blog($payload, $this->hardware, [$this->gaming]);
        $response = $this->get(route('blog.admin', ['title' => $payload]))->assertOk()
            ->assertSee($payload)->assertDontSee($payload, false);
        $this->assertSame([$blog->getKey()], $response->viewData('blogs')->modelKeys());
        $this->blog('Інша новина');
        foreach (['title', 'categoryName'] as $field) {
            $response = $this->get(route('blog.admin', [$field => "' OR 1=1 --"]))->assertOk();
            $this->assertSame(0, $response->viewData('blogs')->total());
        }
        $this->assertDatabaseCount('blog', 2);
    }

    public function test_admin_eager_loads_all_page_relations_without_n_plus_one_queries(): void
    {
        $author = User::factory()->create();
        // Warm authorization once so both measurements use the same cache state.
        $this->get(route('blog.admin', ['lang' => 'en']))->assertOk();
        $counts = [];
        foreach (range(1, 2) as $size) {
            $blog = $this->blog('Новина '.$size, $this->hardware, [$this->gaming, $this->pc]);
            $blog->update(['user_id' => $author->getKey()]);
            $blog->translations()->create(['locale' => 'en', 'title' => 'English '.$size]);
            DB::flushQueryLog();
            DB::enableQueryLog();
            try {
                $response = $this->get(route('blog.admin', ['lang' => 'en']))->assertOk();
                $counts[] = count(DB::getQueryLog());
            } finally {
                DB::disableQueryLog();
            }
            foreach ($response->viewData('blogs') as $record) {
                foreach (['category', 'filters', 'author', 'translations'] as $relation) {
                    $this->assertTrue($record->relationLoaded($relation));
                }
                $this->assertCount(1, $record->translations);
                $this->assertSame('en', $record->translations->first()->locale);
            }
        }
        $this->assertSame($counts[0], $counts[1]);
    }

    public function test_public_filter_remains_independent_from_admin_filters(): void
    {
        $match = $this->blog('Публічна новина', $this->events, [$this->gaming, $this->pc]);
        $this->blog('Інша новина', $this->hardware, [$this->pc]);
        $match->translations()->create(['locale' => 'en', 'title' => 'Public news']);
        $response = $this->get(route('blog.index', [
            'filter' => $this->gaming->getKey(), 'lang' => 'en',
            'title' => 'Не збігається', 'category_id' => $this->hardware->getKey(),
        ]))->assertOk()->assertSee('Public news');
        $this->assertSame([$match->getKey()], $response->viewData('blogs')->modelKeys());
        $this->assertSame(6, $response->viewData('blogs')->perPage());
    }

    private function blog(string $title, ?Category $category = null, array $tags = []): Blog
    {
        $blog = Blog::create(['title' => $title, 'category_id' => $category?->getKey()]);
        $blog->filters()->sync(array_map(fn (Filter $tag) => $tag->getKey(), $tags));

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
