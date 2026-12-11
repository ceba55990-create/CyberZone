<?php

namespace Tests;

use Illuminate\Support\Facades\Schema;

abstract class BreezeTestCase extends TestCase
{
    // The parent creates users and legacy tables once on guarded SQLite :memory:.

    protected function createNewsTables(): void
    {
        foreach ([
            'category' => '2026_11_27_000000_create_category_table.php',
            'blog' => '2026_11_27_000001_create_blog_table.php',
            'blog_translations' => '2026_11_27_000002_create_blog_translations_table.php',
            'filter' => '2026_12_01_000000_create_filter_table.php',
            'blog_filter' => '2026_12_01_000001_create_blog_filter_table.php',
        ] as $table => $migration) {
            if (! Schema::hasTable($table)) {
                (require database_path('migrations/'.$migration))->up();
            }
        }
    }
}
