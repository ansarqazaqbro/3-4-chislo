<?php

namespace App\Http\Requests\Admin\Concerns;

use App\Models\Question;
use App\Support\TimezoneHelper;
use Illuminate\Validation\Validator;
use Throwable;

trait ValidatesPollStructure
{
    protected function validatePollDates(Validator $validator): void
    {
        $startsRaw = $this->input('starts_at');
        $endsRaw = $this->input('ends_at');

        $startsUtc = null;
        $endsUtc = null;

        if (is_string($startsRaw) && trim($startsRaw) !== '') {
            try {
                $startsUtc = TimezoneHelper::parseDisplayInputToUtc($startsRaw);
            } catch (Throwable) {
                $validator->errors()->add('starts_at', 'Некорректная дата начала.');
            }
        }

        if (is_string($endsRaw) && trim($endsRaw) !== '') {
            try {
                $endsUtc = TimezoneHelper::parseDisplayInputToUtc($endsRaw);
            } catch (Throwable) {
                $validator->errors()->add('ends_at', 'Некорректная дата окончания.');
            }
        }

        if ($startsUtc !== null && $endsUtc !== null && $endsUtc->lessThanOrEqualTo($startsUtc)) {
            $validator->errors()->add('ends_at', 'Дата окончания должна быть позже даты начала.');
        }
    }

    protected function validateQuestionsPayload(Validator $validator): void
    {
        $questions = $this->input('questions');

        if (! is_array($questions) || $questions === []) {
            $validator->errors()->add('questions', 'Добавьте хотя бы один вопрос.');

            return;
        }

        foreach (array_values($questions) as $qIndex => $qData) {
            if (! is_array($qData)) {
                $validator->errors()->add("questions.{$qIndex}.text", 'Некорректный формат вопроса.');
                continue;
            }

            $type = $qData['type'] ?? '';
            $text = trim((string) ($qData['text'] ?? ''));

            if (! in_array($type, Question::TYPES, true)) {
                $validator->errors()->add("questions.{$qIndex}.type", 'Выберите допустимый тип вопроса.');
            }

            if ($text === '') {
                $validator->errors()->add("questions.{$qIndex}.text", 'Введите текст вопроса.');
            } elseif (mb_strlen($text, 'UTF-8') > 500) {
                $validator->errors()->add("questions.{$qIndex}.text", 'Текст вопроса не должен превышать 500 символов.');
            }

            if (in_array($type, [Question::TYPE_SINGLE, Question::TYPE_MULTIPLE], true)) {
                $options = $qData['options'] ?? [];
                if (! is_array($options)) {
                    $validator->errors()->add("questions.{$qIndex}.options", 'Укажите варианты ответа.');
                    continue;
                }

                $count = count($options);
                if ($count < 2 || $count > 6) {
                    $validator->errors()->add("questions.{$qIndex}.options", 'Количество вариантов ответа должно быть от 2 до 6.');
                }

                $seen = [];
                foreach (array_values($options) as $oIndex => $optData) {
                    $optText = is_array($optData) ? trim((string) ($optData['text'] ?? '')) : '';
                    $path = "questions.{$qIndex}.options.{$oIndex}.text";

                    if ($optText === '') {
                        $validator->errors()->add($path, 'Введите текст варианта ответа.');
                        continue;
                    }

                    if (mb_strlen($optText, 'UTF-8') > 128) {
                        $validator->errors()->add($path, 'Вариант ответа не должен превышать 128 символов.');
                        continue;
                    }

                    $normalized = mb_strtolower($optText, 'UTF-8');
                    if (isset($seen[$normalized])) {
                        $validator->errors()->add($path, 'Варианты ответа в вопросе не должны повторяться.');
                        continue;
                    }

                    $seen[$normalized] = true;
                }

                if ($type === Question::TYPE_MULTIPLE) {
                    $min = filter_var($qData['min_choices'] ?? null, FILTER_VALIDATE_INT);
                    $max = filter_var($qData['max_choices'] ?? null, FILTER_VALIDATE_INT);

                    if ($min === false || $min < 1) {
                        $validator->errors()->add("questions.{$qIndex}.min_choices", 'Минимум выбора должен быть не меньше 1.');
                    } elseif ($count >= 2 && $min > $count) {
                        $validator->errors()->add("questions.{$qIndex}.min_choices", 'Минимум не может превышать число вариантов.');
                    }

                    if ($max === false || $max < 1) {
                        $validator->errors()->add("questions.{$qIndex}.max_choices", 'Укажите корректный максимум выбора.');
                    } elseif ($min !== false && $max < $min) {
                        $validator->errors()->add("questions.{$qIndex}.max_choices", 'Максимум не может быть меньше минимума.');
                    } elseif ($count >= 2 && $max > $count) {
                        $validator->errors()->add("questions.{$qIndex}.max_choices", 'Максимум не может превышать число вариантов.');
                    }
                }
            } elseif ($type === Question::TYPE_SCALE) {
                $scaleMax = filter_var($qData['scale_max'] ?? null, FILTER_VALIDATE_INT);
                if (! in_array($scaleMax, [5, 10], true)) {
                    $validator->errors()->add("questions.{$qIndex}.scale_max", 'Размер шкалы должен быть 5 или 10.');
                }
            }
        }
    }
}
