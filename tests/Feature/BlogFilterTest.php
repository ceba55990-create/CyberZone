<?php

namespace Tests\Feature;

use App\Models\Blog;
use App\Models\Filter;
use Illuminate\Database\MySqlConnection;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use LogicException;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class BlogFilterTest extends TestCase
{
    private const FILTER_MIGRATION = '2026_12_01_000000_create_filter_table.php';

    private const PIVOT_MIGRATION = '2026_12_01_000001_create_blog_filter_table.php';

    protected function setUp(): void
    {
        parent::setUp();

        // The parent guards SQLite :memory: before any migrations or fixture writes.
        Schema::enableForeignKeyConstraints();

        foreach ([
            '2026_11_27_000000_create_category_table.php',
            '2026_11_27_000001_create_blog_table.php',
            '2026_11_27_000002_create_blog_translations_table.php',
            self::FILTER_MIGRATION,
            self::PIVOT_MIGRATION,
        ] as $migrationFile) {
            (require database_path('migrations/'.$migrationFile))->up();
        }
    }

    public function test_filter_schema_and_model_support_nullable_descriptions_without_timestamps(): void
    {
        $this->assertSame(['filter_id', 'filter_name', 'filter_description'], Schema::getColumnListing('filter'));
        $columns = collect(Schema::getColumns('filter'))->keyBy('name');
        $this->assertFalse($columns['filter_name']['nullable']);
        $this->assertTrue($columns['filter_description']['nullable']);
        $this->assertSame('text', $columns['filter_description']['type_name']);
        $this->assertTrue(collect(Schema::getIndexes('filter'))->contains(
            fn (array $index) => $index['primary'] && $index['columns'] === ['filter_id'],
        ));

        $filter = Filter::create(['filter_name' => 'Hardware']);
        $this->assertSame('filter', $filter->getTable());
        $this->assertSame('filter_id', $filter->getKeyName());
        $this->assertFalse($filter->usesTimestamps());
        $this->assertSame(['filter_name', 'filter_description'], $filter->getFillable());
        $this->assertNotNull($filter->getKey());
        $this->assertNull($filter->fresh()->filter_description);

        $filter->update(['filter_name' => 'Gaming hardware', 'filter_description' => 'PC components.']);
        $this->assertDatabaseHas('filter', [
            'filter_id' => $filter->getKey(), 'filter_name' => 'Gaming hardware', 'filter_description' => 'PC components.',
        ]);
    }

    public function test_pivot_has_only_two_required_columns_a_composite_primary_key_and_cascading_foreign_keys(): void
    {
        $this->assertSame(['blog_id', 'filter_id'], Schema::getColumnListing('blog_filter'));
        foreach (Schema::getColumns('blog_filter') as $column) {
            $this->assertFalse($column['nullable']);
        }
        $this->assertTrue(collect(Schema::getIndexes('blog_filter'))->contains(
            fn (array $index) => $index['primary'] && $index['unique'] && $index['columns'] === ['blog_id', 'filter_id'],
        ));

        $foreignKeys = collect(Schema::getForeignKeys('blog_filter'))->keyBy(fn (array $key) => $key['columns'][0]);
        $this->assertCount(2, $foreignKeys);
        foreach (['blog_id' => 'blog', 'filter_id' => 'filter'] as $column => $table) {
            $this->assertSame([$column], $foreignKeys[$column]['columns']);
            $this->assertSame($table, $foreignKeys[$column]['foreign_table']);
            $this->assertSame([$column], $foreignKeys[$column]['foreign_columns']);
            $this->assertSame('cascade', $foreignKeys[$column]['on_delete']);
        }
    }

    public function test_both_relations_attach_and_eager_load_many_records_using_custom_primary_keys(): void
    {
        $first = $this->blog(42);
        $second = $this->blog(84);
        $hardware = $this->filter(73);
        $games = $this->filter(91);

        $first->filters()->attach([$hardware->getKey(), $games->getKey()]);
        $hardware->blogs()->attach($second->getKey());

        $blogs = Blog::with('filters')->get()->keyBy('blog_id');
        $filters = Filter::with('blogs')->get()->keyBy('filter_id');
        $this->assertEqualsCanonicalizing([73, 91], $blogs[42]->filters->modelKeys());
        $this->assertSame([73], $blogs[84]->filters->modelKeys());
        $this->assertEqualsCanonicalizing([42, 84], $filters[73]->blogs->modelKeys());
        $this->assertSame([42], $filters[91]->blogs->modelKeys());
        $this->assertSame(2, $first->filters()->count());
        $this->assertSame(2, $hardware->blogs()->count());
        $this->assertDatabaseCount('blog_filter', 3);
    }

    public function test_sync_and_detach_modify_only_links_and_keep_unrelated_pairs(): void
    {
        $first = $this->blog(42);
        $second = $this->blog(84);
        $hardware = $this->filter(73);
        $games = $this->filter(91);
        $first->filters()->attach($hardware->getKey());
        $second->filters()->attach($hardware->getKey());

        $first->filters()->sync([$games->getKey()]);
        $this->assertSame([91], $first->fresh()->filters->modelKeys());
        $this->assertSame([73], $second->fresh()->filters->modelKeys());
        $games->blogs()->detach($first->getKey());
        $this->assertTrue($first->fresh()->filters->isEmpty());
        $this->assertTrue($games->fresh()->blogs->isEmpty());
        $this->assertDatabaseCount('blog_filter', 1);
        $this->assertDatabaseCount('blog', 2);
        $this->assertDatabaseCount('filter', 2);
    }

    public function test_duplicate_blog_filter_pair_is_rejected_by_the_database(): void
    {
        $blog = $this->blog(42);
        $filter = $this->filter(73);
        $blog->filters()->attach($filter->getKey());

        $this->expectException(QueryException::class);
        $this->expectExceptionMessage('UNIQUE constraint failed: blog_filter.blog_id, blog_filter.filter_id');
        $filter->blogs()->attach($blog->getKey());
    }

    #[DataProvider('invalidPivotKeys')]
    public function test_pivot_rejects_missing_parents_and_null_keys(?int $blogId, ?int $filterId, string $message): void
    {
        $this->blog(42);
        $this->filter(73);

        $this->expectException(QueryException::class);
        $this->expectExceptionMessage($message);
        DB::table('blog_filter')->insert(['blog_id' => $blogId, 'filter_id' => $filterId]);
    }

    public static function invalidPivotKeys(): array
    {
        return [
            'missing blog' => [999, 73, 'FOREIGN KEY constraint failed'],
            'missing filter' => [42, 999, 'FOREIGN KEY constraint failed'],
            'null blog' => [null, 73, 'NOT NULL constraint failed'],
            'null filter' => [42, null, 'NOT NULL constraint failed'],
        ];
    }

    #[DataProvider('parentTables')]
    public function test_deleting_either_parent_cascades_only_to_its_pivot_rows(string $table, string $key, int $id): void
    {
        $first = $this->blog(42);
        $second = $this->blog(84);
        $hardware = $this->filter(73);
        $games = $this->filter(91);
        foreach ([$first, $second] as $blog) {
            $blog->filters()->attach([$hardware->getKey(), $games->getKey()]);
        }

        // A direct delete verifies database cascades independently of Eloquent events.
        DB::table($table)->where($key, $id)->delete();

        $this->assertDatabaseMissing('blog_filter', [$key => $id]);
        $this->assertDatabaseCount('blog_filter', 2);
        $this->assertDatabaseHas('blog_filter', ['blog_id' => 84, 'filter_id' => 91]);
        $this->assertDatabaseCount('blog', $table === 'blog' ? 1 : 2);
        $this->assertDatabaseCount('filter', $table === 'filter' ? 1 : 2);
    }

    public static function parentTables(): array
    {
        return [
            'delete blog' => ['blog', 'blog_id', 42],
            'delete filter' => ['filter', 'filter_id', 73],
        ];
    }

    public function test_migrations_roll_back_in_reverse_order_and_can_be_reapplied(): void
    {
        $this->blog(42);
        $pivotMigration = require database_path('migrations/'.self::PIVOT_MIGRATION);
        $filterMigration = require database_path('migrations/'.self::FILTER_MIGRATION);
        $pivotMigration->down();
        $filterMigration->down();

        $this->assertFalse(Schema::hasTable('blog_filter'));
        $this->assertFalse(Schema::hasTable('filter'));
        $this->assertDatabaseHas('blog', ['blog_id' => 42]);

        $filterMigration->up();
        $pivotMigration->up();
        $this->assertTrue(Schema::hasTable('filter'));
        $this->assertTrue(Schema::hasTable('blog_filter'));
    }

    public function test_new_migrations_sort_after_lab_five_and_create_filter_before_pivot(): void
    {
        $files = array_map('basename', glob(database_path('migrations/*.php')));
        sort($files);
        $this->assertSame(
            [self::FILTER_MIGRATION, self::PIVOT_MIGRATION],
            array_slice($files, array_search(self::FILTER_MIGRATION, $files, true), 2),
        );
        $this->assertLessThan(
            array_search(self::FILTER_MIGRATION, $files, true),
            array_search('2026_11_27_000002_create_blog_translations_table.php', $files, true),
        );
    }

    public function test_mysql_migration_sql_is_generated_without_connecting_to_a_database(): void
    {
        $connection = new MySqlConnection(function () {
            throw new LogicException('This SQL compilation test must never open a database connection.');
        });
        $connection->useDefaultSchemaGrammar();
        $sqliteSchema = Schema::getFacadeRoot();
        Schema::swap($connection->getSchemaBuilder());

        try {
            $queries = $connection->pretend(function () {
                (require database_path('migrations/'.self::FILTER_MIGRATION))->up();
                (require database_path('migrations/'.self::PIVOT_MIGRATION))->up();
                (require database_path('migrations/'.self::PIVOT_MIGRATION))->down();
                (require database_path('migrations/'.self::FILTER_MIGRATION))->down();
            });
        } finally {
            Schema::swap($sqliteSchema);
        }

        $this->assertSame([
            'create table `filter` (`filter_id` bigint unsigned not null auto_increment primary key, `filter_name` varchar(100) not null, `filter_description` text null)',
            'create table `blog_filter` (`blog_id` bigint unsigned not null, `filter_id` bigint unsigned not null, primary key (`blog_id`, `filter_id`))',
            'alter table `blog_filter` add constraint `blog_filter_blog_id_foreign` foreign key (`blog_id`) references `blog` (`blog_id`) on delete cascade',
            'alter table `blog_filter` add constraint `blog_filter_filter_id_foreign` foreign key (`filter_id`) references `filter` (`filter_id`) on delete cascade',
            'drop table if exists `blog_filter`',
            'drop table if exists `filter`',
        ], array_column($queries, 'query'));
    }

    private function blog(int $id): Blog
    {
        $blog = new Blog(['title' => 'CyberZone news '.$id]);
        $blog->blog_id = $id;
        $blog->save();

        return $blog;
    }

    private function filter(int $id): Filter
    {
        $filter = new Filter(['filter_name' => 'Topic '.$id]);
        $filter->filter_id = $id;
        $filter->save();

        return $filter;
    }
}
