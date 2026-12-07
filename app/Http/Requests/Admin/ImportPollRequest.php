<?php

namespace App\Http\Requests\Admin;

use App\Models\Poll;
use Illuminate\Foundation\Http\FormRequest;

class ImportPollRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('import', Poll::class) ?? false;
    }

    public function rules(): array
    {
        return [
            'file' => ['required', 'file', 'max:2048'],
        ];
    }

    public function messages(): array
    {
        return [
            'file.required' => 'Выберите JSON-файл для импорта.',
            'file.file' => 'Необходимо загрузить корректный файл.',
            'file.max' => 'Размер файла не должен превышать 2 МБ.',
        ];
    }
}
