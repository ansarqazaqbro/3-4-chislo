<?php

namespace App\Http\Requests\Admin;

use App\Http\Requests\Admin\Concerns\ValidatesPollStructure;
use App\Models\Poll;
use App\Models\Question;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class UpdatePollRequest extends FormRequest
{
    use ValidatesPollStructure;

    public function authorize(): bool
    {
        $poll = $this->route('poll');

        return $poll instanceof Poll && ($this->user()?->can('update', $poll) ?? false);
    }

    public function rules(): array
    {
        /** @var Poll $poll */
        $poll = $this->route('poll');
        $hasResponses = $poll->hasResponses();

        return [
            'title' => ['required', 'string', 'min:3', 'max:255'],
            'description' => ['nullable', 'string', 'max:2000'],
            'category_id' => ($poll->isDraft() || ! $hasResponses)
                ? ['required', 'integer', 'exists:categories,id']
                : ['nullable', 'integer'],
            'starts_at' => ['nullable', 'string'],
            'ends_at' => ['nullable', 'string'],
            'questions' => ['required', 'array', 'min:1'],
        ];
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->input('title'))) {
            $this->merge(['title' => trim($this->input('title'))]);
        }
    }

    public function after(): array
    {
        return [
            function (Validator $validator): void {
                $this->validatePollDates($validator);
                $this->validateQuestionsPayload($validator);

                /** @var Poll $poll */
                $poll = $this->route('poll');
                $poll->loadMissing('questions.options');

                if ($poll->isDraft()) {
                    return;
                }

                if ($poll->hasResponses()
                    && $this->filled('category_id')
                    && (int) $this->input('category_id') !== (int) $poll->category_id) {
                    $validator->errors()->add('category_id', 'После появления ответов категорию опроса менять нельзя.');
                }

                $this->validateLockedStructure($validator, $poll);
            },
        ];
    }

    private function validateLockedStructure(Validator $validator, Poll $poll): void
    {
        $submitted = array_values((array) $this->input('questions', []));
        $existing = $poll->questions->values();

        if (count($submitted) !== $existing->count()) {
            $validator->errors()->add('questions', 'После публикации нельзя добавлять или удалять вопросы.');

            return;
        }

        foreach ($existing as $idx => $question) {
            $qInput = $submitted[$idx] ?? [];
            $submittedId = isset($qInput['id']) ? (int) $qInput['id'] : $question->id;

            if ($submittedId !== $question->id) {
                $validator->errors()->add("questions.{$idx}.text", 'Нельзя изменять состав или порядок вопросов после публикации.');
            }

            if (($qInput['type'] ?? $question->type) !== $question->type) {
                $validator->errors()->add("questions.{$idx}.type", 'Нельзя изменять тип вопроса после публикации.');
            }

            if (array_key_exists('is_required', $qInput) && (bool) $qInput['is_required'] !== (bool) $question->is_required) {
                $validator->errors()->add("questions.{$idx}.is_required", 'Нельзя изменять обязательность вопроса после публикации.');
            }

            if ($question->type === Question::TYPE_MULTIPLE) {
                if ((int) ($qInput['min_choices'] ?? $question->min_choices) !== (int) $question->min_choices) {
                    $validator->errors()->add("questions.{$idx}.min_choices", 'Нельзя изменять min после публикации.');
                }
                if ((int) ($qInput['max_choices'] ?? $question->max_choices) !== (int) $question->max_choices) {
                    $validator->errors()->add("questions.{$idx}.max_choices", 'Нельзя изменять max после публикации.');
                }
            }

            if ($question->type === Question::TYPE_SCALE) {
                if ((int) ($qInput['scale_max'] ?? $question->scale_max) !== (int) $question->scale_max) {
                    $validator->errors()->add("questions.{$idx}.scale_max", 'Нельзя изменять размер шкалы после публикации.');
                }
            }

            if (in_array($question->type, [Question::TYPE_SINGLE, Question::TYPE_MULTIPLE], true)) {
                $submittedOptions = array_values((array) ($qInput['options'] ?? []));
                $existingOptions = $question->options->values();

                if (count($submittedOptions) !== $existingOptions->count()) {
                    $validator->errors()->add("questions.{$idx}.options", 'Нельзя добавлять или удалять варианты ответов после публикации.');
                }
            }
        }
    }
}
