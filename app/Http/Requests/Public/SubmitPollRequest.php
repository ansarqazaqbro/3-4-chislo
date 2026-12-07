<?php

namespace App\Http\Requests\Public;

use App\Models\Poll;
use App\Models\Question;
use App\Models\ShortLink;
use App\Services\SubmissionService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Validation\Validator;

class SubmitPollRequest extends FormRequest
{
    private ?Poll $resolvedPoll = null;

    private ?ShortLink $resolvedShortLink = null;

    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $code = (string) $this->route('code');
        $resolved = app(SubmissionService::class)->resolveForAccess($code, $this);

        if ($resolved['already_completed']) {
            throw new HttpResponseException(
                response()->view('public.already-completed', [
                    'poll' => $resolved['poll'],
                    'shortLink' => $resolved['shortLink'],
                ], 200)
            );
        }

        $this->resolvedPoll = $resolved['poll'];
        $this->resolvedShortLink = $resolved['shortLink'];
    }

    public function rules(): array
    {
        return [
            '_form_token' => ['required', 'string'],
            'answers' => ['nullable', 'array'],
        ];
    }

    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if (! $this->resolvedPoll) {
                    return;
                }

                $answers = (array) $this->input('answers', []);
                $questionsById = $this->resolvedPoll->questions->keyBy('id');

                foreach (array_keys($answers) as $submittedQuestionId) {
                    if (! ctype_digit((string) $submittedQuestionId) || ! $questionsById->has((int) $submittedQuestionId)) {
                        $validator->errors()->add('answers', 'Передан ответ на вопрос, не принадлежащий этому опросу.');

                        return;
                    }
                }

                foreach ($this->resolvedPoll->questions as $question) {
                    $this->validateQuestionAnswer($validator, $question, $answers[$question->id] ?? null);
                }
            },
        ];
    }

    public function resolvedPoll(): Poll
    {
        return $this->resolvedPoll;
    }

    public function resolvedShortLink(): ShortLink
    {
        return $this->resolvedShortLink;
    }

    private function validateQuestionAnswer(Validator $validator, Question $question, mixed $value): void
    {
        $key = "answers.{$question->id}";
        $validOptionIds = $question->options->pluck('id')->all();

        if ($question->type === Question::TYPE_SINGLE) {
            if ($value === null || $value === '') {
                if ($question->is_required) {
                    $validator->errors()->add($key, 'Выберите один вариант ответа.');
                }

                return;
            }

            if (is_array($value) || ! ctype_digit((string) $value) || ! in_array((int) $value, $validOptionIds, true)) {
                $validator->errors()->add($key, 'Выбран недопустимый вариант ответа.');
            }
        } elseif ($question->type === Question::TYPE_MULTIPLE) {
            if ($value === null || $value === [] || $value === '') {
                if ($question->is_required) {
                    $validator->errors()->add($key, "Выберите от {$question->min_choices} до {$question->max_choices} вариантов.");
                }

                return;
            }

            if (! is_array($value)) {
                $validator->errors()->add($key, 'Некорректный формат множественного ответа.');

                return;
            }

            $uniqueIds = [];
            foreach ($value as $optId) {
                if (! ctype_digit((string) $optId) || ! in_array((int) $optId, $validOptionIds, true)) {
                    $validator->errors()->add($key, 'Выбран вариант, не принадлежащий этому вопросу.');

                    return;
                }
                $uniqueIds[(int) $optId] = true;
            }

            $count = count($uniqueIds);
            if ($count < (int) $question->min_choices || $count > (int) $question->max_choices) {
                $validator->errors()->add($key, "Выберите от {$question->min_choices} до {$question->max_choices} вариантов.");
            }
        } elseif ($question->type === Question::TYPE_SCALE) {
            if ($value === null || $value === '') {
                if ($question->is_required) {
                    $validator->errors()->add($key, "Укажите оценку от 1 до {$question->scale_max}.");
                }

                return;
            }

            if (is_array($value) || ! ctype_digit((string) $value)) {
                $validator->errors()->add($key, 'Некорректное значение шкалы.');

                return;
            }

            $intVal = (int) $value;
            if ($intVal < 1 || $intVal > (int) $question->scale_max) {
                $validator->errors()->add($key, "Оценка должна быть от 1 до {$question->scale_max}.");
            }
        } elseif ($question->type === Question::TYPE_TEXT) {
            if ($value === null || (is_string($value) && trim($value) === '')) {
                if ($question->is_required) {
                    $validator->errors()->add($key, 'Введите текстовый ответ.');
                }

                return;
            }

            if (! is_string($value)) {
                $validator->errors()->add($key, 'Ответ должен быть строкой.');

                return;
            }

            if (mb_strlen(trim($value), 'UTF-8') > 500) {
                $validator->errors()->add($key, 'Текстовый ответ не должен превышать 500 символов.');
            }
        }
    }
}
