<?php

namespace Tests\Feature;

use App\Models\Filter;
use Database\Seeders\FilterSeeder;
use Tests\TestCase;

class FilterSeederTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        // The parent verifies SQLite :memory: before any migrations or fixture writes.
        (require database_path('migrations/2026_12_01_000000_create_filter_table.php'))->up();
    }

    public function test_seeder_creates_exactly_the_eight_requested_labels(): void
    {
        $this->seed(FilterSeeder::class);

        $this->assertDatabaseCount('filter', 8);
        $this->assertEqualsCanonicalizing([
            'CS2', 'Dota 2', 'Турніри', 'Кіберспорт', 'Обладнання', 'Новини', 'Технології', 'Події',
        ], Filter::pluck('filter_name')->all());
        $this->assertSame(8, Filter::whereNull('filter_description')->count());
    }

    public function test_repeated_seeding_preserves_existing_rows_without_creating_duplicates(): void
    {
        $this->seed(FilterSeeder::class);
        $before = Filter::orderBy('filter_id')->get()->toArray();

        $this->seed(FilterSeeder::class);

        $this->assertDatabaseCount('filter', 8);
        $this->assertSame($before, Filter::orderBy('filter_id')->get()->toArray());
        $this->assertSame(8, Filter::distinct()->count('filter_name'));
    }

    public function test_seeder_reuses_existing_labels_and_preserves_descriptions_and_custom_labels(): void
    {
        $existing = Filter::create([
            'filter_name' => 'Турніри',
            'filter_description' => 'Клубні турніри CyberZone.',
        ]);
        $custom = Filter::create([
            'filter_name' => 'Спільнота',
            'filter_description' => 'Мітка, додана адміністратором.',
        ]);
        $existingAttributes = $existing->fresh()->getAttributes();
        $customAttributes = $custom->fresh()->getAttributes();

        $this->seed(FilterSeeder::class);
        $this->seed(FilterSeeder::class);

        $this->assertDatabaseCount('filter', 9);
        $this->assertSame(1, Filter::where('filter_name', 'Турніри')->count());
        $this->assertSame($existingAttributes, $existing->fresh()->getAttributes());
        $this->assertSame($customAttributes, $custom->fresh()->getAttributes());
        $this->assertDatabaseHas('filter', ['filter_name' => 'CS2', 'filter_description' => null]);
        $this->assertDatabaseHas('filter', ['filter_name' => 'Події', 'filter_description' => null]);
    }
}
