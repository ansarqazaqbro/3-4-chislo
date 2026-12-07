<?php

namespace App\Http\Requests\Admin;

use App\Models\Category;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class StoreCategoryRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('create', Category::class) ?? false;
    }

    public function rules(): array
    {
        return [
            'title' => ['required', 'string', 'min:3', 'max:255'],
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
                $title = (string) $this->input('title', '');
                if ($title === '') {
                    return;
                }

                $exists = Category::where('normalized_title', Category::normalizeTitle($title))->exists();
                if ($exists) {
                    $validator->errors()->add('title', 'Категория с таким названием уже существует.');
                }
            },
        ];
    }
}
