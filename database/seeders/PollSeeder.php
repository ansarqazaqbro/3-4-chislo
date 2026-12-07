<?php

namespace Database\Seeders;

use App\Models\Category;
use App\Models\Poll;
use App\Models\Question;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Database\Seeder;
use RuntimeException;

class PollSeeder extends Seeder
{
    public function run(): void
    {
        $path = base_path('media/polls.json');
        $items = json_decode((string) file_get_contents($path), true);

        if (! is_array($items)) {
            throw new RuntimeException('Invalid media/polls.json');
        }

        $admin = User::where('login', 'admin')->first();

        foreach ($items as $item) {
            $categoryName = trim((string) ($item['category'] ?? ''));
            $category = Category::where('normalized_title', Category::normalizeTitle($categoryName))->first();

            if (! $category) {
                throw new RuntimeException("Category '{$categoryName}' not found while seeding polls.");
            }

            $poll = Poll::create([
                'category_id' => $category->id,
                'created_by' => $admin?->id,
                'title' => trim((string) $item['title']),
                'description' => $item['description'] ?? null,
                'status' => $item['status'] ?? Poll::STATUS_DRAFT,
                'starts_at' => ! empty($item['starts_at']) ? Carbon::parse($item['starts_at'])->setTimezone('UTC') : null,
                'ends_at' => ! empty($item['ends_at']) ? Carbon::parse($item['ends_at'])->setTimezone('UTC') : null,
            ]);

            foreach (array_values($item['questions'] ?? []) as $qIndex => $qData) {
                $type = (string) $qData['type'];

                $question = $poll->questions()->create([
                    'position' => $qIndex + 1,
                    'type' => $type,
                    'text' => trim((string) $qData['text']),
                    'is_required' => (bool) ($qData['required'] ?? true),
                    'min_choices' => $type === Question::TYPE_MULTIPLE ? (int) ($qData['min_choices'] ?? 1) : null,
                    'max_choices' => $type === Question::TYPE_MULTIPLE ? (int) ($qData['max_choices'] ?? 1) : null,
                    'scale_max' => $type === Question::TYPE_SCALE ? (int) ($qData['scale_max'] ?? 5) : null,
                ]);

                if (in_array($type, [Question::TYPE_SINGLE, Question::TYPE_MULTIPLE], true)) {
                    foreach (array_values($qData['options'] ?? []) as $oIndex => $optText) {
                        $text = is_array($optText) ? (string) ($optText['text'] ?? '') : (string) $optText;
                        $question->options()->create([
                            'position' => $oIndex + 1,
                            'text' => trim($text),
                        ]);
                    }
                }
            }
        }
    }
}
