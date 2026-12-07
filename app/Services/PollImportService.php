<?php

namespace App\Services;

use App\Models\Category;
use App\Models\Poll;
use App\Models\Question;
use App\Models\User;
use App\Support\TimezoneHelper;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use JsonException;
use Throwable;

class PollImportService
{
    public function importFromJson(string $rawJson, User $author): Poll
    {
        $normalized = $this->parseAndValidate($rawJson);

        return DB::transaction(function () use ($normalized, $author): Poll {
            return AuditLogger::withAction('imported', function () use ($normalized, $author): Poll {
                $poll = Poll::create([
                    'category_id' => $normalized['category_id'],
                    'created_by' => $author->id,
                    'title' => $normalized['title'],
                    'description' => $normalized['description'],
                    'status' => Poll::STATUS_DRAFT,
                    'starts_at' => $normalized['starts_at'],
                    'ends_at' => $normalized['ends_at'],
                ]);

                foreach ($normalized['questions'] as $index => $qData) {
                    $question = $poll->questions()->create([
                        'position' => $index + 1,
                        'type' => $qData['type'],
                        'text' => $qData['text'],
                        'is_required' => $qData['required'],
                        'min_choices' => $qData['min_choices'],
                        'max_choices' => $qData['max_choices'],
                        'scale_max' => $qData['scale_max'],
                    ]);

                    foreach ($qData['options'] as $optIndex => $optText) {
                        $question->options()->create([
                            'position' => $optIndex + 1,
                            'text' => $optText,
                        ]);
                    }
                }

                return $poll->load('questions.options', 'category');
            });
        });
    }

    /**
     * Parses raw JSON and validates structure and every question/option rule,
     * throwing ValidationException with exact dotted field paths on any error.
     *
     * @return array<string, mixed>
     */
    public function parseAndValidate(string $rawJson): array
    {
        try {
            $data = json_decode($rawJson, true, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException $e) {
            throw ValidationException::withMessages([
                'file' => 'Некорректный JSON-файл: '.$e->getMessage(),
            ]);
        }

        if (! is_array($data) || array_is_list($data)) {
            throw ValidationException::withMessages([
                'file' => 'Корневой элемент JSON должен быть объектом опроса.',
            ]);
        }

        $errors = [];

        $title = is_string($data['title'] ?? null) ? trim($data['title']) : '';
        if ($title === '') {
            $errors['title'][] = 'Поле title обязательно и должно быть строкой.';
        } elseif (mb_strlen($title, 'UTF-8') < 3 || mb_strlen($title, 'UTF-8') > 255) {
            $errors['title'][] = 'Поле title должно содержать от 3 до 255 символов.';
        }

        $description = null;
        if (array_key_exists('description', $data) && $data['description'] !== null) {
            if (! is_string($data['description'])) {
                $errors['description'][] = 'Поле description должно быть строкой или null.';
            } else {
                $trimmedDesc = trim($data['description']);
                if (mb_strlen($trimmedDesc, 'UTF-8') > 2000) {
                    $errors['description'][] = 'Поле description не должно превышать 2000 символов.';
                }
                $description = $trimmedDesc === '' ? null : $trimmedDesc;
            }
        }

        $categoryId = $this->resolveCategoryId($data, $errors);

        $startsAt = $this->parseJsonDate($data['starts_at'] ?? null, 'starts_at', $errors);
        $endsAt = $this->parseJsonDate($data['ends_at'] ?? null, 'ends_at', $errors);

        if ($startsAt !== null && $endsAt !== null && $endsAt->lessThanOrEqualTo($startsAt)) {
            $errors['ends_at'][] = 'Дата окончания ends_at должна быть позже starts_at.';
        }

        $normalizedQuestions = [];
        $questions = $data['questions'] ?? null;
        if (! is_array($questions) || $questions === [] || ! array_is_list($questions)) {
            $errors['questions'][] = 'Поле questions обязательно и должно быть непустым массивом вопросов.';
        } else {
            foreach ($questions as $qIndex => $qItem) {
                $normalizedQuestions[] = $this->validateQuestion($qItem, $qIndex, $errors);
            }
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        return [
            'title' => $title,
            'description' => $description,
            'category_id' => $categoryId,
            'starts_at' => $startsAt,
            'ends_at' => $endsAt,
            'questions' => $normalizedQuestions,
        ];
    }

    private function resolveCategoryId(array $data, array &$errors): ?int
    {
        if (array_key_exists('category_id', $data) && $data['category_id'] !== null) {
            if (! is_int($data['category_id']) && ! ctype_digit((string) $data['category_id'])) {
                $errors['category_id'][] = 'Поле category_id должно быть целым числом.';

                return null;
            }

            $category = Category::find((int) $data['category_id']);
            if (! $category) {
                $errors['category_id'][] = 'Категория с указанным category_id не найдена.';

                return null;
            }

            return $category->id;
        }

        if (is_string($data['category'] ?? null) && trim($data['category']) !== '') {
            $normalized = Category::normalizeTitle($data['category']);
            $category = Category::where('normalized_title', $normalized)->first();
            if (! $category) {
                $errors['category'][] = 'Категория с таким названием не найдена в системе.';

                return null;
            }

            return $category->id;
        }

        $errors['category'][] = 'Укажите существующую категорию (category или category_id).';

        return null;
    }

    private function parseJsonDate(mixed $value, string $field, array &$errors): ?Carbon
    {
        if ($value === null || $value === '') {
            return null;
        }

        if (! is_string($value)) {
            $errors[$field][] = "Поле {$field} должно быть строкой с датой и временем или null.";

            return null;
        }

        try {
            $hasExplicitZone = (bool) preg_match('/(Z|[+-]\d{2}:?\d{2})$/i', trim($value));
            $dt = $hasExplicitZone
                ? Carbon::parse($value)
                : Carbon::parse($value, TimezoneHelper::displayTimezone());

            return $dt->setTimezone('UTC');
        } catch (Throwable) {
            $errors[$field][] = "Поле {$field} содержит некорректный формат даты/времени.";

            return null;
        }
    }

    private function validateQuestion(mixed $qItem, int $qIndex, array &$errors): array
    {
        $prefix = "questions.{$qIndex}";

        if (! is_array($qItem)) {
            $errors[$prefix][] = 'Вопрос должен быть JSON-объектом.';

            return [];
        }

        $type = $qItem['type'] ?? null;
        if (! is_string($type) || ! in_array($type, Question::TYPES, true)) {
            $errors["{$prefix}.type"][] = 'Допустимые типы вопроса: single, multiple, scale, text.';
        }

        $text = is_string($qItem['text'] ?? null) ? trim($qItem['text']) : '';
        if ($text === '') {
            $errors["{$prefix}.text"][] = 'Текст вопроса обязателен.';
        } elseif (mb_strlen($text, 'UTF-8') > 500) {
            $errors["{$prefix}.text"][] = 'Текст вопроса не должен превышать 500 символов.';
        }

        $required = true;
        if (array_key_exists('required', $qItem)) {
            if (! is_bool($qItem['required'])) {
                $errors["{$prefix}.required"][] = 'Поле required должно быть boolean (true/false).';
            } else {
                $required = $qItem['required'];
            }
        }

        $options = [];
        $minChoices = null;
        $maxChoices = null;
        $scaleMax = null;

        if (in_array($type, [Question::TYPE_SINGLE, Question::TYPE_MULTIPLE], true)) {
            $rawOptions = $qItem['options'] ?? null;
            if (! is_array($rawOptions) || ! array_is_list($rawOptions)) {
                $errors["{$prefix}.options"][] = 'Для вопросов типов single и multiple обязателен массив options.';
            } else {
                $count = count($rawOptions);
                if ($count < 2 || $count > 6) {
                    $errors["{$prefix}.options"][] = 'Количество вариантов ответа должно быть от 2 до 6.';
                }

                $seen = [];
                foreach ($rawOptions as $oIndex => $optItem) {
                    $optPath = "{$prefix}.options.{$oIndex}.text";
                    if (! is_array($optItem) || ! is_string($optItem['text'] ?? null)) {
                        $errors[$optPath][] = 'Каждый вариант ответа должен быть объектом вида {"text": "..."}.';
                        continue;
                    }

                    $optText = trim($optItem['text']);
                    if ($optText === '') {
                        $errors[$optPath][] = 'Текст варианта ответа не может быть пустым.';
                        continue;
                    }

                    if (mb_strlen($optText, 'UTF-8') > 128) {
                        $errors[$optPath][] = 'Вариант ответа не должен превышать 128 символов.';
                        continue;
                    }

                    $normalizedOpt = mb_strtolower($optText, 'UTF-8');
                    if (isset($seen[$normalizedOpt])) {
                        $errors[$optPath][] = 'Варианты ответа в пределах одного вопроса должны быть уникальны (без учёта регистра).';
                        continue;
                    }

                    $seen[$normalizedOpt] = true;
                    $options[] = $optText;
                }

                if ($type === Question::TYPE_MULTIPLE) {
                    $minRaw = $qItem['min_choices'] ?? null;
                    $maxRaw = $qItem['max_choices'] ?? null;

                    if (! is_int($minRaw)) {
                        $errors["{$prefix}.min_choices"][] = 'Поле min_choices обязательно и должно быть целым числом.';
                    } else {
                        $minChoices = $minRaw;
                        if ($minChoices < 1) {
                            $errors["{$prefix}.min_choices"][] = 'min_choices не может быть меньше 1.';
                        } elseif ($count >= 2 && $minChoices > $count) {
                            $errors["{$prefix}.min_choices"][] = 'min_choices не может превышать количество вариантов.';
                        }
                    }

                    if (! is_int($maxRaw)) {
                        $errors["{$prefix}.max_choices"][] = 'Поле max_choices обязательно и должно быть целым числом.';
                    } else {
                        $maxChoices = $maxRaw;
                        if ($minChoices !== null && $maxChoices < $minChoices) {
                            $errors["{$prefix}.max_choices"][] = 'max_choices не может быть меньше min_choices.';
                        } elseif ($count >= 2 && $maxChoices > $count) {
                            $errors["{$prefix}.max_choices"][] = 'max_choices не может превышать количество вариантов.';
                        }
                    }
                }
            }
        } elseif ($type === Question::TYPE_SCALE) {
            $scaleRaw = $qItem['scale_max'] ?? null;
            if (! is_int($scaleRaw) || ! in_array($scaleRaw, [5, 10], true)) {
                $errors["{$prefix}.scale_max"][] = 'Для типа scale поле scale_max должно быть равно 5 или 10.';
            } else {
                $scaleMax = $scaleRaw;
            }

            if (! empty($qItem['options'])) {
                $errors["{$prefix}.options"][] = 'Вопросы типа scale не должны содержать options.';
            }
        } elseif ($type === Question::TYPE_TEXT) {
            if (! empty($qItem['options'])) {
                $errors["{$prefix}.options"][] = 'Вопросы типа text не должны содержать options.';
            }
        }

        return [
            'type' => $type,
            'text' => $text,
            'required' => $required,
            'min_choices' => $minChoices,
            'max_choices' => $maxChoices,
            'scale_max' => $scaleMax,
            'options' => $options,
        ];
    }
}
