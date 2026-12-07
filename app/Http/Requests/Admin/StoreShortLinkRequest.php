<?php

namespace App\Http\Requests\Admin;

use App\Models\ShortLink;
use App\Support\TimezoneHelper;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;
use Throwable;

class StoreShortLinkRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('create', ShortLink::class) ?? false;
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'min:1', 'max:64'],
            'response_limit' => ['nullable', 'integer', 'min:1', 'max:10000000'],
            'expires_at' => ['nullable', 'string'],
            'is_active' => ['nullable', 'boolean'],
        ];
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->input('name'))) {
            $this->merge(['name' => trim($this->input('name'))]);
        }

        if ($this->has('limit') && ! $this->has('response_limit')) {
            $this->merge(['response_limit' => $this->input('limit')]);
        }

        if ($this->input('response_limit') === '') {
            $this->merge(['response_limit' => null]);
        }
    }

    public function after(): array
    {
        return [
            function (Validator $validator): void {
                $rawExpires = $this->input('expires_at');
                if (! is_string($rawExpires) || trim($rawExpires) === '') {
                    return;
                }

                try {
                    $utc = TimezoneHelper::parseDisplayInputToUtc($rawExpires);
                    if ($utc === null || ! $utc->isFuture()) {
                        $validator->errors()->add('expires_at', 'Срок действия ссылки должен быть в будущем.');
                    }
                } catch (Throwable) {
                    $validator->errors()->add('expires_at', 'Некорректный формат даты и времени.');
                }
            },
        ];
    }
}
