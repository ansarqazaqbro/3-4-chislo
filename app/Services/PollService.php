<?php

namespace App\Services;

use App\Models\Poll;
use App\Models\Question;
use App\Models\QuestionOption;
use App\Models\User;
use App\Support\TimezoneHelper;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class PollService
{
    public function createPoll(array $data, User $author): Poll
    {
        return DB::transaction(function () use ($data, $author): Poll {
            $poll = Poll::create([
                'category_id' => (int) $data['category_id'],
                'created_by' => $author->id,
                'title' => trim((string) $data['title']),
                'description' => $this->normalizeDescription($data['description'] ?? null),
                'status' => Poll::STATUS_DRAFT,
                'starts_at' => $this->parseUtcDate($data['starts_at'] ?? null),
                'ends_at' => $this->parseUtcDate($data['ends_at'] ?? null),
            ]);

            $this->createQuestionsForPoll($poll, $data['questions'] ?? []);

            return $poll->load('questions.options', 'category');
        });
    }

    public function updatePoll(Poll $poll, array $data): Poll
    {
        return DB::transaction(function () use ($poll, $data): Poll {
            $poll->load('questions.options');
            $hasResponses = $poll->hasResponses();

            if ($poll->isDraft()) {
                $poll->update([
                    'category_id' => (int) $data['category_id'],
                    'title' => trim((string) $data['title']),
                    'description' => $this->normalizeDescription($data['description'] ?? null),
                    'starts_at' => $this->parseUtcDate($data['starts_at'] ?? null),
                    'ends_at' => $this->parseUtcDate($data['ends_at'] ?? null),
                ]);

                $this->syncDraftQuestions($poll, $data['questions'] ?? []);

                return $poll->fresh(['questions.options', 'category']);
            }

            // Published or closed poll: enforce strict edit rules.
            $updatePayload = [
                'title' => trim((string) $data['title']),
                'description' => $this->normalizeDescription($data['description'] ?? null),
                'starts_at' => $this->parseUtcDate($data['starts_at'] ?? null),
                'ends_at' => $this->parseUtcDate($data['ends_at'] ?? null),
            ];

            if (! $hasResponses && isset($data['category_id'])) {
                $updatePayload['category_id'] = (int) $data['category_id'];
            } elseif ($hasResponses && isset($data['category_id']) && (int) $data['category_id'] !== (int) $poll->category_id) {
                throw ValidationException::withMessages([
                    'category_id' => 'Нельзя менять категорию опроса после получения ответов.',
                ]);
            }

            $poll->update($updatePayload);
            $this->updateLockedPollTexts($poll, $data['questions'] ?? []);

            return $poll->fresh(['questions.options', 'category']);
        });
    }

    public function changeStatus(Poll $poll, string $newStatus): Poll
    {
        if ($newStatus === Poll::STATUS_DRAFT) {
            throw ValidationException::withMessages([
                'status' => 'Возврат опроса в статус черновика запрещён.',
            ]);
        }

        if ($poll->status === $newStatus) {
            return $poll;
        }

        $poll->load('questions.options');

        if ($poll->isDraft() && $newStatus === Poll::STATUS_CLOSED) {
            throw ValidationException::withMessages([
                'status' => 'Черновик нельзя сразу закрыть, сначала опубликуйте опрос.',
            ]);
        }

        if ($newStatus === Poll::STATUS_PUBLISHED) {
            if (! $this->validateQuestionsStructure($poll)) {
                throw ValidationException::withMessages([
                    'status' => 'Для публикации опрос должен содержать минимум один корректный вопрос.',
                ]);
            }

            if ($poll->isClosed() && $poll->ends_at !== null && $poll->ends_at->isPast()) {
                throw ValidationException::withMessages([
                    'status' => 'Нельзя повторно опубликовать опрос, дата окончания которого уже прошла.',
                ]);
            }
        }

        $poll->update(['status' => $newStatus]);

        return $poll->fresh();
    }

    public function deletePoll(Poll $poll): void
    {
        $poll->delete();
    }

    public function validateQuestionsStructure(Poll $poll): bool
    {
        $poll->loadMissing('questions.options');

        if ($poll->questions->isEmpty()) {
            return false;
        }

        foreach ($poll->questions as $question) {
            if (trim((string) $question->text) === '') {
                return false;
            }

            if (in_array($question->type, [Question::TYPE_SINGLE, Question::TYPE_MULTIPLE], true)) {
                $optionsCount = $question->options->count();
                if ($optionsCount < 2 || $optionsCount > 6) {
                    return false;
                }

                $normalized = [];
                foreach ($question->options as $option) {
                    $key = mb_strtolower(trim((string) $option->text), 'UTF-8');
                    if ($key === '' || isset($normalized[$key])) {
                        return false;
                    }
                    $normalized[$key] = true;
                }

                if ($question->type === Question::TYPE_MULTIPLE) {
                    $min = (int) $question->min_choices;
                    $max = (int) $question->max_choices;
                    if ($min < 1 || $max < $min || $max > $optionsCount) {
                        return false;
                    }
                }
            } elseif ($question->type === Question::TYPE_SCALE) {
                if (! in_array((int) $question->scale_max, [5, 10], true)) {
                    return false;
                }
            }
        }

        return true;
    }

    private function createQuestionsForPoll(Poll $poll, array $questions): void
    {
        foreach (array_values($questions) as $index => $qData) {
            $question = $poll->questions()->create($this->buildQuestionPayload($qData, $index + 1));

            if (in_array($question->type, [Question::TYPE_SINGLE, Question::TYPE_MULTIPLE], true)) {
                foreach (array_values($qData['options'] ?? []) as $optIndex => $optData) {
                    $question->options()->create([
                        'position' => $optIndex + 1,
                        'text' => trim((string) ($optData['text'] ?? '')),
                    ]);
                }
            }
        }
    }

    private function syncDraftQuestions(Poll $poll, array $questionsInput): void
    {
        $existingQuestions = $poll->questions->keyBy('id');
        $keptQuestionIds = [];

        foreach (array_values($questionsInput) as $index => $qData) {
            $questionId = isset($qData['id']) ? (int) $qData['id'] : null;
            $payload = $this->buildQuestionPayload($qData, $index + 1);

            if ($questionId && $existingQuestions->has($questionId)) {
                /** @var Question $question */
                $question = $existingQuestions->get($questionId);
                $question->update($payload);
            } else {
                $question = $poll->questions()->create($payload);
            }

            $keptQuestionIds[] = $question->id;

            if (in_array($question->type, [Question::TYPE_SINGLE, Question::TYPE_MULTIPLE], true)) {
                $this->syncQuestionOptions($question, $qData['options'] ?? []);
            } else {
                $question->options()->delete();
            }
        }

        $poll->questions()->whereNotIn('id', $keptQuestionIds)->delete();
    }

    private function syncQuestionOptions(Question $question, array $optionsInput): void
    {
        $existingOptions = $question->options()->get()->keyBy('id');
        $keptOptionIds = [];

        foreach (array_values($optionsInput) as $optIndex => $optData) {
            $optionId = isset($optData['id']) ? (int) $optData['id'] : null;
            $payload = [
                'position' => $optIndex + 1,
                'text' => trim((string) ($optData['text'] ?? '')),
            ];

            if ($optionId && $existingOptions->has($optionId)) {
                /** @var QuestionOption $option */
                $option = $existingOptions->get($optionId);
                $option->update($payload);
            } else {
                $option = $question->options()->create($payload);
            }

            $keptOptionIds[] = $option->id;
        }

        $question->options()->whereNotIn('id', $keptOptionIds)->delete();
    }

    private function updateLockedPollTexts(Poll $poll, array $questionsInput): void
    {
        $existingQuestions = $poll->questions->values();

        if (count($questionsInput) !== $existingQuestions->count()) {
            throw ValidationException::withMessages([
                'questions' => 'Нельзя добавлять или удалять вопросы у опубликованного или закрытого опроса.',
            ]);
        }

        foreach (array_values($questionsInput) as $index => $qData) {
            /** @var Question $question */
            $question = $existingQuestions->get($index);
            $submittedId = isset($qData['id']) ? (int) $qData['id'] : $question->id;

            if ($submittedId !== $question->id) {
                throw ValidationException::withMessages([
                    "questions.{$index}.text" => 'Нельзя менять порядок или состав вопросов у опубликованного или закрытого опроса.',
                ]);
            }

            if (isset($qData['type']) && $qData['type'] !== $question->type) {
                throw ValidationException::withMessages([
                    "questions.{$index}.type" => 'Нельзя изменять тип вопроса после публикации.',
                ]);
            }

            if (array_key_exists('is_required', $qData) && (bool) $qData['is_required'] !== (bool) $question->is_required) {
                throw ValidationException::withMessages([
                    "questions.{$index}.is_required" => 'Нельзя изменять обязательность вопроса после публикации.',
                ]);
            }

            if ($question->type === Question::TYPE_MULTIPLE) {
                if ((isset($qData['min_choices']) && (int) $qData['min_choices'] !== (int) $question->min_choices)
                    || (isset($qData['max_choices']) && (int) $qData['max_choices'] !== (int) $question->max_choices)) {
                    throw ValidationException::withMessages([
                        "questions.{$index}.min_choices" => 'Нельзя изменять ограничения min/max после публикации.',
                    ]);
                }
            }

            if ($question->type === Question::TYPE_SCALE) {
                if (isset($qData['scale_max']) && (int) $qData['scale_max'] !== (int) $question->scale_max) {
                    throw ValidationException::withMessages([
                        "questions.{$index}.scale_max" => 'Нельзя изменять размер шкалы после публикации.',
                    ]);
                }
            }

            $question->update([
                'text' => trim((string) ($qData['text'] ?? $question->text)),
            ]);

            if (in_array($question->type, [Question::TYPE_SINGLE, Question::TYPE_MULTIPLE], true)) {
                $existingOptions = $question->options->values();
                $submittedOptions = array_values($qData['options'] ?? []);

                if (count($submittedOptions) !== $existingOptions->count()) {
                    throw ValidationException::withMessages([
                        "questions.{$index}.options" => 'Нельзя добавлять или удалять варианты ответов после публикации.',
                    ]);
                }

                foreach ($submittedOptions as $optIndex => $optData) {
                    /** @var QuestionOption $option */
                    $option = $existingOptions->get($optIndex);
                    $submittedOptId = isset($optData['id']) ? (int) $optData['id'] : $option->id;

                    if ($submittedOptId !== $option->id) {
                        throw ValidationException::withMessages([
                            "questions.{$index}.options.{$optIndex}.text" => 'Нельзя менять состав вариантов после публикации.',
                        ]);
                    }

                    $option->update([
                        'text' => trim((string) ($optData['text'] ?? $option->text)),
                    ]);
                }
            }
        }
    }

    private function buildQuestionPayload(array $qData, int $position): array
    {
        $type = (string) $qData['type'];

        return [
            'position' => $position,
            'type' => $type,
            'text' => trim((string) $qData['text']),
            'is_required' => (bool) ($qData['is_required'] ?? true),
            'min_choices' => $type === Question::TYPE_MULTIPLE ? (int) $qData['min_choices'] : null,
            'max_choices' => $type === Question::TYPE_MULTIPLE ? (int) $qData['max_choices'] : null,
            'scale_max' => $type === Question::TYPE_SCALE ? (int) $qData['scale_max'] : null,
        ];
    }

    private function normalizeDescription(mixed $description): ?string
    {
        if ($description === null) {
            return null;
        }

        $trimmed = trim((string) $description);

        return $trimmed === '' ? null : $trimmed;
    }

    private function parseUtcDate(mixed $value): mixed
    {
        if ($value === null || $value === '') {
            return null;
        }

        if ($value instanceof CarbonInterface) {
            return $value->copy()->setTimezone('UTC');
        }

        return TimezoneHelper::parseDisplayInputToUtc((string) $value);
    }
}
