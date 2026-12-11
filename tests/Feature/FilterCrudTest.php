<?php

namespace Tests\Feature;

use App\Models\Blog;
use App\Models\Filter;
use DOMDocument;
use DOMXPath;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\AuthenticatedTestCase;

class FilterCrudTest extends AuthenticatedTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(\Database\Seeders\RbacSeeder::class);
        auth()->user()->assignRole('admin');

        // Tests\TestCase guards SQLite :memory: before any migration or fixture writes.
        Schema::enableForeignKeyConstraints();
        foreach ([
            '2026_11_27_000000_create_category_table.php',
            '2026_11_27_000001_create_blog_table.php',
            '2026_11_27_000002_create_blog_translations_table.php',
            '2026_12_01_000000_create_filter_table.php',
            '2026_12_01_000001_create_blog_filter_table.php',
        ] as $migrationFile) {
            (require database_path('migrations/'.$migrationFile))->up();
        }
    }

    public function test_empty_index_and_create_form_use_the_shared_layout_and_filter_styles(): void
    {
        $this->get(route('filters.index'))->assertOk()->assertViewIs('filters.index')
            ->assertSee('Міток поки немає.')
            ->assertSee('href="'.route('filters.create').'"', false);

        $response = $this->get(route('filters.create'))->assertOk()->assertViewIs('filters.create')
            ->assertSee('method="POST" action="'.route('filters.store').'"', false)
            ->assertSee('name="_token"', false)
            ->assertSee('name="filter_name" type="text" required maxlength="100"', false)
            ->assertSee('name="filter_description"', false)
            ->assertSee('href="'.route('filters.index').'"', false)
            ->assertSee('href="'.asset('css/filters.css').'"', false)
            ->assertSee('CYBER<span>ZONE</span>', false)
            ->assertSee('Made by Vsevolod Yaremich');

        $this->assertSame(1, $this->document($response->getContent())->query('//footer')->length);
        $this->assertFalse(Route::has('filters.show'));
    }

    public function test_index_sorts_paginates_and_displays_edit_and_confirmed_delete_actions(): void
    {
        for ($number = 12; $number >= 1; $number--) {
            Filter::create(['filter_name' => sprintf('Topic %02d', $number)]);
        }
        $filter = Filter::where('filter_name', 'Topic 01')->firstOrFail();
        $filter->update(['filter_description' => 'Опис першої мітки.']);

        $first = $this->get(route('filters.index'))->assertOk()
            ->assertViewHas('filters', fn (LengthAwarePaginator $filters) => $filters->total() === 12 && $filters->perPage() === 10)
            ->assertSeeInOrder(['Topic 01', 'Topic 02', 'Topic 10'])
            ->assertDontSee('Topic 11')->assertSee($filter->filter_description)->assertSee('Без опису')
            ->assertSee('href="'.route('filters.edit', $filter).'"', false)
            ->assertSee('action="'.route('filters.destroy', $filter).'"', false)
            ->assertSee('name="_token"', false)
            ->assertSee('name="_method" value="DELETE"', false)
            ->assertSee('onsubmit="return confirm(', false)
            ->assertSee('href="'.route('filters.index', ['page' => 2]).'"', false);
        $second = $this->get(route('filters.index', ['page' => 2]))->assertOk()
            ->assertSeeInOrder(['Topic 11', 'Topic 12'])->assertDontSee('Topic 01');

        foreach ([[$first, range(1, 10)], [$second, [11, 12]]] as [$response, $numbers]) {
            $cells = $this->document($response->getContent())->query('//tbody/tr/td[1]');
            $actual = [];
            foreach ($cells as $cell) {
                $actual[] = (int) $cell->textContent;
            }
            $this->assertSame($numbers, $actual);
        }
    }

    public function test_index_displays_each_filters_blog_count_including_zero(): void
    {
        $filters = [
            Filter::create(['filter_name' => 'CS2']),
            Filter::create(['filter_name' => 'Dota 2']),
            $this->existingFilter(),
        ];
        $first = Blog::create(['title' => 'Перша новина']);
        $second = Blog::create(['title' => 'Друга новина']);
        $filters[0]->blogs()->attach([$first->getKey(), $second->getKey()]);
        $filters[1]->blogs()->attach($first->getKey());

        $response = $this->get(route('filters.index'))->assertOk()->assertSee('Кількість новин');
        $records = $response->viewData('filters')->getCollection()->keyBy('filter_id');
        $xpath = $this->document($response->getContent());
        foreach ([2, 1, 0] as $index => $expected) {
            $filter = $filters[$index];
            $this->assertSame($expected, $records[$filter->getKey()]->blogs_count);
            $this->assertFalse($records[$filter->getKey()]->relationLoaded('blogs'));
            $this->assertSame((string) $expected, $xpath->evaluate(
                'string(//tbody/tr[td[2]="'.$filter->filter_name.'"]/td[4])',
            ));
        }
    }

    public function test_displayed_count_increases_after_attach_and_decreases_after_detach(): void
    {
        $filter = $this->existingFilter();
        $first = Blog::create(['title' => 'Перша новина']);
        $second = Blog::create(['title' => 'Друга новина']);

        $this->assertDisplayedBlogCount(0);
        $filter->blogs()->attach($first->getKey());
        $this->assertDisplayedBlogCount(1);
        $filter->blogs()->attach($second->getKey());
        $this->assertDisplayedBlogCount(2);
        $filter->blogs()->detach($first->getKey());
        $this->assertDisplayedBlogCount(1);
        $filter->blogs()->detach($second->getKey());
        $this->assertDisplayedBlogCount(0);

        $this->assertDatabaseCount('blog', 2);
        $this->assertDatabaseCount('filter', 1);
    }

    public function test_counting_news_uses_two_select_queries_for_both_one_and_ten_filters(): void
    {
        $filter = Filter::create(['filter_name' => 'Topic 01']);
        $blog = Blog::create(['title' => 'Новина CyberZone']);
        $filter->blogs()->attach($blog->getKey());
        // The shared menu checks BlogPolicy; warm its authorization cache first.
        $this->get(route('filters.index'))->assertOk();
        DB::enableQueryLog();
        try {
            foreach ([1, 10] as $total) {
                for ($number = 2; $number <= $total; $number++) {
                    $additional = Filter::create(['filter_name' => sprintf('Topic %02d', $number)]);
                    $additional->blogs()->attach($blog->getKey());
                }
                DB::flushQueryLog();
                $response = $this->get(route('filters.index'))->assertOk();
                $selects = collect(DB::getQueryLog())->filter(
                    fn (array $query) => str_starts_with(strtolower($query['query']), 'select'),
                );
                // One SELECT counts pagination rows; the other includes all blogs_count subqueries.
                $this->assertCount(2, $selects);
                $this->assertCount($total, $response->viewData('filters'));
                foreach ($response->viewData('filters') as $record) {
                    $this->assertSame(1, $record->blogs_count);
                    $this->assertFalse($record->relationLoaded('blogs'));
                }
            }
        } finally {
            DB::disableQueryLog();
        }
    }

    public function test_store_saves_only_validated_fields_and_displays_success(): void
    {
        $data = ['filter_name' => 'Кіберспорт', 'filter_description' => 'Новини кіберспорту.'];
        $this->post(route('filters.store'), $data + ['filter_id' => 999, 'created_at' => '2000-01-01'])
            ->assertRedirectToRoute('filters.index')->assertSessionHasNoErrors()
            ->assertSessionHas('success', 'Мітку створено.');

        $this->assertDatabaseHas('filter', $data);
        $this->assertDatabaseMissing('filter', ['filter_id' => 999]);
        $this->assertDatabaseCount('filter', 1);
        $this->get(route('filters.index'))->assertOk()->assertSee('Мітку створено.');
    }

    #[DataProvider('optionalDescriptions')]
    public function test_store_accepts_a_hundred_character_name_and_optional_description(array $description): void
    {
        $name = str_repeat('Ї', 100);
        $this->post(route('filters.store'), ['filter_name' => $name] + $description)
            ->assertRedirectToRoute('filters.index')->assertSessionHasNoErrors();

        $this->assertDatabaseHas('filter', ['filter_name' => $name, 'filter_description' => null]);
    }

    public static function optionalDescriptions(): array
    {
        return ['omitted' => [[]], 'empty' => [['filter_description' => '']], 'null' => [['filter_description' => null]]];
    }

    public function test_edit_binds_the_custom_primary_key_and_prefills_both_fields(): void
    {
        $filter = $this->existingFilter();
        $response = $this->get(route('filters.edit', $filter))->assertOk()->assertViewIs('filters.edit')
            ->assertViewHas('filter', fn (Filter $record) => $record->getKey() === 42)
            ->assertSee('method="POST" action="'.route('filters.update', $filter).'"', false)
            ->assertSee('name="_token"', false)->assertSee('name="_method" value="PUT"', false)
            ->assertSee('Made by Vsevolod Yaremich');
        $xpath = $this->document($response->getContent());
        $this->assertSame($filter->filter_name, $xpath->evaluate('string(//input[@name="filter_name"]/@value)'));
        $this->assertSame($filter->filter_description, $xpath->evaluate('string(//textarea[@name="filter_description"])'));
    }

    #[DataProvider('updateMethods')]
    public function test_update_preserves_the_primary_key_and_blog_links(string $method): void
    {
        $filter = $this->existingFilter();
        $blog = Blog::create(['title' => 'Новина CyberZone']);
        $filter->blogs()->attach($blog);
        $data = ['filter_name' => 'Оновлена мітка', 'filter_description' => 'Новий опис.'];

        $this->{$method}(route('filters.update', $filter), $data + ['filter_id' => 999])
            ->assertRedirectToRoute('filters.index')->assertSessionHasNoErrors()
            ->assertSessionHas('success', 'Мітку оновлено.');

        $this->assertDatabaseHas('filter', ['filter_id' => 42] + $data);
        $this->assertDatabaseCount('filter', 1);
        $this->assertDatabaseHas('blog_filter', ['blog_id' => $blog->getKey(), 'filter_id' => 42]);
        $this->get(route('filters.index'))->assertOk()->assertSee('Мітку оновлено.')->assertSee($data['filter_name']);
    }

    public static function updateMethods(): array
    {
        return [['put'], ['patch']];
    }

    public function test_update_can_clear_the_optional_description(): void
    {
        $filter = $this->existingFilter();
        $this->put(route('filters.update', $filter), ['filter_name' => $filter->filter_name, 'filter_description' => ''])
            ->assertRedirectToRoute('filters.index')->assertSessionHasNoErrors();

        $this->assertNull($filter->fresh()->filter_description);
    }

    #[DataProvider('invalidFilters')]
    public function test_store_validation_rejects_invalid_input_and_renders_errors_safely(array $data, string $field): void
    {
        $this->from(route('filters.create'))->post(route('filters.store'), $data)
            ->assertRedirectToRoute('filters.create')->assertSessionHasErrors($field);
        $this->assertDatabaseCount('filter', 0);
        $response = $this->get(route('filters.create'))->assertOk()
            ->assertSee('id="'.$field.'-error" role="alert"', false);
        $this->assertSame(1, $this->document($response->getContent())->query(
            '//*[@name="'.$field.'" and @aria-invalid="true" and @aria-describedby="'.$field.'-error"]',
        )->length);
    }

    #[DataProvider('invalidFilters')]
    public function test_update_validation_keeps_the_existing_record(array $data, string $field): void
    {
        $filter = $this->existingFilter();
        $before = $filter->fresh()->getAttributes();

        $this->from(route('filters.edit', $filter))->put(route('filters.update', $filter), $data)
            ->assertRedirectToRoute('filters.edit', $filter)->assertSessionHasErrors($field);

        $this->assertSame($before, $filter->fresh()->getAttributes());
        $this->assertDatabaseCount('filter', 1);
        $this->get(route('filters.edit', $filter))->assertOk()->assertSee('id="'.$field.'-error"', false);
    }

    public static function invalidFilters(): array
    {
        return [
            'missing name' => [[], 'filter_name'],
            'empty name' => [['filter_name' => ''], 'filter_name'],
            'whitespace name' => [['filter_name' => '   '], 'filter_name'],
            'long name' => [['filter_name' => str_repeat('Ї', 101)], 'filter_name'],
            'array name' => [['filter_name' => ['CS2']], 'filter_name'],
            'array description' => [['filter_name' => 'CS2', 'filter_description' => ['Опис']], 'filter_description'],
            'numeric description' => [['filter_name' => 'CS2', 'filter_description' => 123], 'filter_description'],
        ];
    }

    public function test_failed_create_preserves_old_values_and_displays_the_validation_message(): void
    {
        $data = ['filter_name' => str_repeat('Ї', 101), 'filter_description' => 'Опис "CS2" <club>'];
        $this->from(route('filters.create'))->post(route('filters.store'), $data)->assertSessionHasErrors('filter_name');
        $response = $this->get(route('filters.create'))->assertOk()
            ->assertSee('Назва мітки не може містити більше 100 символів.');
        $xpath = $this->document($response->getContent());
        $this->assertSame($data['filter_name'], $xpath->evaluate('string(//input[@name="filter_name"]/@value)'));
        $this->assertSame($data['filter_description'], $xpath->evaluate('string(//textarea[@name="filter_description"])'));
    }

    public function test_failed_edit_preserves_empty_old_values_instead_of_using_model_values(): void
    {
        $filter = $this->existingFilter();
        $this->from(route('filters.edit', $filter))->put(route('filters.update', $filter), [
            'filter_name' => '', 'filter_description' => '',
        ])->assertSessionHasErrors('filter_name');
        $response = $this->get(route('filters.edit', $filter))->assertOk()->assertSee('Вкажіть назву мітки.');
        $xpath = $this->document($response->getContent());
        $this->assertSame('', $xpath->evaluate('string(//input[@name="filter_name"]/@value)'));
        $this->assertSame('', $xpath->evaluate('string(//textarea[@name="filter_description"])'));
    }

    public function test_untrusted_names_and_descriptions_are_escaped_in_the_list_and_form(): void
    {
        $payload = '<script>alert("CyberZone")</script>';
        $filter = Filter::create(['filter_name' => $payload, 'filter_description' => $payload]);

        foreach (['filters.index', 'filters.edit'] as $route) {
            $this->get(route($route, $route === 'filters.index' ? [] : [$filter]))->assertOk()
                ->assertSee($payload)->assertDontSee($payload, false);
        }
    }

    public function test_destroy_cascades_only_target_links_and_preserves_all_news_and_other_filters(): void
    {
        $filter = $this->existingFilter();
        $retained = Filter::create(['filter_name' => 'Збережена мітка']);
        $first = Blog::create(['title' => 'Перша новина']);
        $second = Blog::create(['title' => 'Друга новина']);
        foreach ([$first, $second] as $blog) {
            $blog->filters()->attach([$filter->getKey(), $retained->getKey()]);
        }
        $newsBefore = Blog::orderBy('blog_id')->get()->toArray();

        $this->delete(route('filters.destroy', $filter))->assertRedirectToRoute('filters.index')
            ->assertSessionHas('success', 'Мітку видалено.');

        $this->assertDatabaseMissing('filter', ['filter_id' => 42]);
        $this->assertDatabaseMissing('blog_filter', ['filter_id' => 42]);
        $this->assertDatabaseCount('filter', 1);
        $this->assertDatabaseCount('blog_filter', 2);
        $this->assertSame($newsBefore, Blog::orderBy('blog_id')->get()->toArray());
        foreach ([$first, $second] as $blog) {
            $this->assertDatabaseHas('blog_filter', ['blog_id' => $blog->getKey(), 'filter_id' => $retained->getKey()]);
        }
        $this->get(route('filters.index'))->assertOk()->assertSee('Мітку видалено.');
    }

    public function test_unlinked_filter_can_be_deleted(): void
    {
        $filter = $this->existingFilter();
        $this->delete(route('filters.destroy', $filter))->assertRedirectToRoute('filters.index');
        $this->assertDatabaseCount('filter', 0);
        $this->assertDatabaseCount('blog_filter', 0);
    }

    public function test_unknown_filter_returns_404_for_edit_update_and_delete(): void
    {
        $this->get(route('filters.edit', 999999))->assertNotFound();
        $this->put(route('filters.update', 999999), ['filter_name' => 'CS2'])->assertNotFound();
        $this->delete(route('filters.destroy', 999999))->assertNotFound();
    }

    private function assertDisplayedBlogCount(int $expected): void
    {
        $response = $this->get(route('filters.index'))->assertOk();
        $this->assertSame($expected, $response->viewData('filters')->first()->blogs_count);
        $this->assertSame((string) $expected, $this->document($response->getContent())->evaluate('string(//tbody/tr/td[4])'));
    }

    private function existingFilter(): Filter
    {
        $filter = new Filter(['filter_name' => 'Турніри', 'filter_description' => 'Клубні турніри CyberZone.']);
        $filter->filter_id = 42;
        $filter->save();

        return $filter;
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
