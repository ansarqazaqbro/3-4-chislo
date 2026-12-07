<?php

namespace App\Services;

use App\Models\Poll;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class PollCopyService
{
    public function copy(Poll $source, User $author): Poll
    {
        $source->loadMissing('questions.options');

        return DB::transaction(function () use ($source, $author): Poll {
            $newTitle = $this->generateUniqueCopyTitle($source->title);

            return AuditLogger::withAction('copied', function () use ($source, $author, $newTitle): Poll {
                $copy = Poll::create([
                    'category_id' => $source->category_id,
                    'created_by' => $author->id,
                    'title' => $newTitle,
                    'description' => $source->description,
                    'status' => Poll::STATUS_DRAFT,
                    'starts_at' => $source->starts_at,
                    'ends_at' => $source->ends_at,
                ]);

                foreach ($source->questions as $question) {
                    $newQuestion = $copy->questions()->create([
                        'position' => $question->position,
                        'type' => $question->type,
                        'text' => $question->text,
                        'is_required' => $question->is_required,
                        'min_choices' => $question->min_choices,
                        'max_choices' => $question->max_choices,
                        'scale_max' => $question->scale_max,
                    ]);

                    foreach ($question->options as $option) {
                        $newQuestion->options()->create([
                            'position' => $option->position,
                            'text' => $option->text,
                        ]);
                    }
                }

                return $copy->load('questions.options');
            });
        });
    }

    private function generateUniqueCopyTitle(string $originalTitle): string
    {
        $baseTitle = preg_replace('/\s*\(копия(?:\s+\d+)?\)$/u', '', trim($originalTitle)) ?? trim($originalTitle);
        $baseTitle = $baseTitle !== '' ? $baseTitle : trim($originalTitle);

        $firstCandidate = $this->fitTitleWithSuffix($baseTitle, ' (копия)');
        if (! $this->titleExists($firstCandidate)) {
            return $firstCandidate;
        }

        $counter = 2;
        while (true) {
            $candidate = $this->fitTitleWithSuffix($baseTitle, " (копия {$counter})");
            if (! $this->titleExists($candidate)) {
                return $candidate;
            }
            $counter++;
        }
    }

    private function fitTitleWithSuffix(string $base, string $suffix): string
    {
        $maxBaseLength = 255 - mb_strlen($suffix, 'UTF-8');
        $trimmedBase = Str::substr($base, 0, max(1, $maxBaseLength));

        return $trimmedBase.$suffix;
    }

    private function titleExists(string $title): bool
    {
        return Poll::withTrashed()->where('title', $title)->exists();
    }
}
