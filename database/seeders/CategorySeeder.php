<?php

namespace Database\Seeders;

use App\Models\Category;
use Illuminate\Database\Seeder;
use RuntimeException;

class CategorySeeder extends Seeder
{
    public function run(): void
    {
        $path = base_path('media/categories.json');
        $items = json_decode((string) file_get_contents($path), true);

        if (! is_array($items)) {
            throw new RuntimeException('Invalid media/categories.json');
        }

        foreach ($items as $item) {
            $title = trim((string) ($item['title'] ?? ''));
            if ($title === '') {
                continue;
            }

            Category::updateOrCreate(
                ['normalized_title' => Category::normalizeTitle($title)],
                ['title' => $title]
            );
        }
    }
}
