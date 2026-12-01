<?php

namespace Database\Seeders;

use App\Models\Filter;
use Illuminate\Database\Seeder;

class FilterSeeder extends Seeder
{
    public function run(): void
    {
        $names = [
            'CS2',
            'Dota 2',
            'Турніри',
            'Кіберспорт',
            'Обладнання',
            'Новини',
            'Технології',
            'Події',
        ];

        foreach ($names as $name) {
            Filter::firstOrCreate(['filter_name' => $name]);
        }
    }
}
