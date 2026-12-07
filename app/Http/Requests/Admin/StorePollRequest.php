<?php

namespace App\Http\Requests\Admin;

use App\Http\Requests\Admin\Concerns\ValidatesPollStructure;
use App\Models\Poll;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class StorePollRequest extends FormRequest
{
    use ValidatesPollStructure;

    public function authorize(): bool
    {
        return $this->user()?->can('create', Poll::class) ?? false;
    }

    public function rules(): array
    {
        return [
            'title' => ['required', 'string', 'min:3', 'max:255'],
            'description' => ['nullable', 'string', 'max:2000'],
            'category_id' => ['required', 'integer', 'exists:categories,id'],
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
            },
        ];
    }
}
