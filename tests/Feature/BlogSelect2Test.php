<?php

namespace Tests\Feature;

use App\Models\Blog;
use App\Models\Category;
use App\Models\Filter;
use DOMDocument;
use DOMXPath;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class BlogSelect2Test extends TestCase
{
    private Category $category;

    protected function setUp(): void
    {
        parent::setUp();

        // The parent guards SQLite :memory: before any migration or fixture writes.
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

        $this->category = Category::create(['category_name' => 'Новини']);
        foreach ([73 => 'CS2', 91 => 'Dota 2', 105 => 'Турніри'] as $id => $name) {
            $filter = new Filter(['filter_name' => $name]);
            $filter->filter_id = $id;
            $filter->save();
        }
    }

    public function test_create_form_lists_filters_and_edit_preselects_existing_custom_keys(): void
    {
        $create = $this->get(route('blog.create'))->assertOk()->assertSeeInOrder(['CS2', 'Dota 2', 'Турніри']);
        $xpath = $this->document($create->getContent());
        $this->assertSame(1, $xpath->query('//select[@name="filters[]" and @multiple and @data-blog-filters]')->length);
        $this->assertSame(0, $xpath->query('//select[@id="filters"]/option[@selected]')->length);

        $blog = Blog::create($this->payload());
        $blog->filters()->attach([73, 105]);
        $edit = $this->get(route('blog.edit', $blog))->assertOk()
            ->assertViewHas('blog', fn (Blog $record) => $record->relationLoaded('filters'));
        $this->assertSame(['73', '105'], $this->selectedFilters($edit->getContent()));
    }

    public function test_store_creates_a_blog_with_multiple_filters_without_mass_assigning_filters(): void
    {
        $previous = Blog::preventsSilentlyDiscardingAttributes();
        Blog::preventSilentlyDiscardingAttributes();
        try {
            $response = $this->post(route('blog.store'), $this->payload() + ['filters' => ['73', '91']]);
        } finally {
            Blog::preventSilentlyDiscardingAttributes($previous);
        }

        $blog = Blog::firstOrFail();
        $response->assertRedirectToRoute('blog.show', $blog)->assertSessionHasNoErrors();
        $this->assertEqualsCanonicalizing([73, 91], $blog->filters->modelKeys());
        $this->assertSame($this->category->getKey(), $blog->category_id);
        $this->assertDatabaseCount('blog_filter', 2);
        $this->assertDatabaseCount('blog', 1);
    }

    public function test_store_without_filters_creates_an_untagged_blog(): void
    {
        $this->post(route('blog.store'), $this->payload())->assertSessionHasNoErrors();
        $this->assertTrue(Blog::firstOrFail()->filters->isEmpty());
        $this->assertDatabaseCount('blog_filter', 0);
    }

    public function test_update_replaces_filters_and_repeated_saving_keeps_the_same_pairs(): void
    {
        $blog = Blog::create($this->payload());
        $other = Blog::create(['title' => 'Інша новина']);
        $blog->filters()->attach([73, 91]);
        $other->filters()->attach(73);
        $data = array_replace($this->payload(), ['title' => 'Оновлена новина', 'filters' => [91, 105]]);

        $previous = Blog::preventsSilentlyDiscardingAttributes();
        Blog::preventSilentlyDiscardingAttributes();
        try {
            foreach (['put', 'patch'] as $method) {
                $this->{$method}(route('blog.update', $blog), $data)
                    ->assertRedirectToRoute('blog.show', $blog)->assertSessionHasNoErrors();
                $this->assertEqualsCanonicalizing([91, 105], $blog->fresh()->filters->modelKeys());
                $this->assertDatabaseCount('blog_filter', 3);
            }
        } finally {
            Blog::preventSilentlyDiscardingAttributes($previous);
        }

        $this->assertSame([73], $other->fresh()->filters->modelKeys());
        $this->assertDatabaseHas('blog', ['blog_id' => $blog->getKey(), 'title' => 'Оновлена новина', 'category_id' => $this->category->getKey()]);
    }

    #[DataProvider('emptyFilters')]
    public function test_update_clears_all_filters_without_deleting_labels_or_other_blog_links(array $input): void
    {
        $blog = Blog::create($this->payload());
        $other = Blog::create(['title' => 'Інша новина']);
        $blog->filters()->attach([73, 91]);
        $other->filters()->attach(73);

        $this->put(route('blog.update', $blog), $this->payload() + $input)
            ->assertRedirectToRoute('blog.show', $blog)->assertSessionHasNoErrors();

        $this->assertTrue($blog->fresh()->filters->isEmpty());
        $this->assertSame([73], $other->fresh()->filters->modelKeys());
        $this->assertDatabaseCount('filter', 3);
        $this->assertDatabaseCount('blog_filter', 1);
    }

    public static function emptyFilters(): array
    {
        return ['omitted by browser' => [[]], 'explicit empty array' => [['filters' => []]]];
    }

    #[DataProvider('invalidFilters')]
    public function test_store_rejects_invalid_filters_before_creating_a_blog(mixed $filters, string $field): void
    {
        $this->from(route('blog.create'))->post(route('blog.store'), $this->payload() + ['filters' => $filters])
            ->assertRedirectToRoute('blog.create')->assertSessionHasErrors($field);

        $this->assertDatabaseCount('blog', 0);
        $this->assertDatabaseCount('blog_filter', 0);
        $this->get(route('blog.create'))->assertOk()->assertSee('id="filters-error" role="alert"', false);
    }

    #[DataProvider('invalidFilters')]
    public function test_update_rejects_invalid_filters_without_changing_content_or_links(mixed $filters, string $field): void
    {
        $blog = Blog::create($this->payload());
        $blog->filters()->attach(73);
        $before = $blog->fresh()->getAttributes();
        $data = array_replace($this->payload(), ['title' => 'Заборонена зміна', 'filters' => $filters]);

        $this->from(route('blog.edit', $blog))->put(route('blog.update', $blog), $data)
            ->assertRedirectToRoute('blog.edit', $blog)->assertSessionHasErrors($field);

        $this->assertSame($before, $blog->fresh()->getAttributes());
        $this->assertSame([73], $blog->fresh()->filters->modelKeys());
        $this->get(route('blog.edit', $blog))->assertOk()->assertSee('id="filters-error"', false);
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
            'same integer and string' => [[73, '73'], 'filters.0'],
            'nested array' => [[[73]], 'filters.0'],
            'null ID' => [[null], 'filters.0'],
        ];
    }

    public function test_failed_create_preserves_selected_filters_from_old_input(): void
    {
        $data = array_replace($this->payload(), ['title' => '', 'filters' => ['91', '105']]);
        $this->from(route('blog.create'))->post(route('blog.store'), $data)->assertSessionHasErrors('title');

        $response = $this->get(route('blog.create'))->assertOk();
        $this->assertSame(['91', '105'], $this->selectedFilters($response->getContent()));
    }

    public function test_failed_edit_preserves_replacement_filters_instead_of_existing_links(): void
    {
        $blog = Blog::create($this->payload());
        $blog->filters()->attach(73);
        $data = array_replace($this->payload(), ['title' => '', 'filters' => [91]]);
        $this->from(route('blog.edit', $blog))->put(route('blog.update', $blog), $data)->assertSessionHasErrors('title');

        $response = $this->get(route('blog.edit', $blog))->assertOk();
        $this->assertSame(['91'], $this->selectedFilters($response->getContent()));
        $this->assertSame([73], $blog->fresh()->filters->modelKeys());
    }

    #[DataProvider('emptyFilters')]
    public function test_failed_edit_preserves_a_cleared_selection(array $input): void
    {
        $blog = Blog::create($this->payload());
        $blog->filters()->attach(73);
        $data = array_replace($this->payload(), ['title' => '']) + $input;
        $this->from(route('blog.edit', $blog))->put(route('blog.update', $blog), $data)->assertSessionHasErrors('title');

        $response = $this->get(route('blog.edit', $blog))->assertOk();
        $this->assertSame([], $this->selectedFilters($response->getContent()));
        $this->assertSame([73], $blog->fresh()->filters->modelKeys());
    }

    public function test_show_keeps_tags_and_category_when_switching_between_ukrainian_and_english(): void
    {
        $blog = Blog::create($this->payload());
        $blog->filters()->attach([73, 105]);
        $blog->translations()->create(['locale' => 'en', 'title' => 'CyberZone tournament']);

        foreach (['uk' => $blog->title, 'en' => 'CyberZone tournament'] as $lang => $title) {
            $this->get(route('blog.show', ['blog' => $blog, 'lang' => $lang]))->assertOk()
                ->assertSee($title)->assertSee('Категорія: Новини')
                ->assertSee('aria-label="Мітки новини"', false)
                ->assertSee('CS2')->assertSee('Турніри')->assertDontSee('Dota 2')
                ->assertViewHas('blog', fn (Blog $record) => $record->relationLoaded('filters'));
        }
    }

    public function test_filter_names_are_escaped_in_options_and_tags_and_empty_blogs_have_no_tag_section(): void
    {
        $payload = '<script>alert("CyberZone")</script>';
        Filter::findOrFail(73)->update(['filter_name' => $payload]);
        $blog = Blog::create($this->payload());
        $this->get(route('blog.show', $blog))->assertOk()->assertDontSee('aria-label="Мітки новини"', false);
        $blog->filters()->attach(73);

        foreach (['blog.create', 'blog.show'] as $route) {
            $this->get(route($route, $route === 'blog.show' ? [$blog] : []))->assertOk()
                ->assertSee($payload)->assertDontSee($payload, false);
        }
    }

    private function payload(): array
    {
        return [
            'title' => 'Турнір CyberZone', 'description' => 'Новини клубу.', 'text' => 'Повний текст новини.',
            'category_id' => $this->category->getKey(),
        ];
    }

    private function selectedFilters(string $html): array
    {
        $selected = [];
        foreach ($this->document($html)->query('//select[@id="filters"]/option[@selected]') as $option) {
            $selected[] = $option->getAttribute('value');
        }

        return $selected;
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
