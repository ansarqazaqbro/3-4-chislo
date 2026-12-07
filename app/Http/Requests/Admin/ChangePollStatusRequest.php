<?php

namespace App\Http\Requests\Admin;

use App\Models\Poll;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ChangePollStatusRequest extends FormRequest
{
    public function authorize(): bool
    {
        $poll = $this->route('poll');

        return $poll instanceof Poll && ($this->user()?->can('changeStatus', $poll) ?? false);
    }

    public function rules(): array
    {
        return [
            'status' => ['required', 'string', Rule::in([Poll::STATUS_DRAFT, Poll::STATUS_PUBLISHED, Poll::STATUS_CLOSED])],
        ];
    }
}
