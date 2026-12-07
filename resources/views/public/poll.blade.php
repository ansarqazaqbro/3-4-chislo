@extends('layouts.public')

@section('title', $poll->title)

@section('content')
<div class="poll-card">
    <h1 class="poll-title">{{ $poll->title }}</h1>
    @if ($poll->description)
        <p class="poll-description">{{ $poll->description }}</p>
    @endif

    @if ($errors->has('_form_token') || $errors->has('answers'))
        <div class="alert-error">
            {{ $errors->first('_form_token') ?: $errors->first('answers') }}
        </div>
    @endif

    <form method="POST" action="{{ route('public.poll.submit', $shortLink->code) }}">
        @csrf
        <input type="hidden" name="_form_token" value="{{ $formToken }}">

        @foreach ($poll->questions as $question)
            <div class="question-block">
                <div class="question-title">
                    {{ $question->position }}. {{ $question->text }}
                    @if ($question->is_required)
                        <span class="required-mark">*</span>
                    @endif
                </div>

                @if ($question->type === 'single')
                    <div class="choice-list">
                        @foreach ($question->options as $option)
                            <label class="choice-item">
                                <input type="radio"
                                       name="answers[{{ $question->id }}]"
                                       value="{{ $option->id }}"
                                       @checked((string) old("answers.{$question->id}") === (string) $option->id)>
                                <span>{{ $option->text }}</span>
                            </label>
                        @endforeach
                    </div>
                @elseif ($question->type === 'multiple')
                    <div class="hint">Выберите от {{ $question->min_choices }} до {{ $question->max_choices }} вариантов.</div>
                    @php
                        $selected = array_map('strval', (array) old("answers.{$question->id}", []));
                    @endphp
                    <div class="choice-list">
                        @foreach ($question->options as $option)
                            <label class="choice-item">
                                <input type="checkbox"
                                       name="answers[{{ $question->id }}][]"
                                       value="{{ $option->id }}"
                                       @checked(in_array((string) $option->id, $selected, true))>
                                <span>{{ $option->text }}</span>
                            </label>
                        @endforeach
                    </div>
                @elseif ($question->type === 'scale')
                    <div class="hint">Шкала от 1 до {{ $question->scale_max }}.</div>
                    <div class="scale-row">
                        @for ($i = 1; $i <= $question->scale_max; $i++)
                            <label class="scale-item">
                                <input type="radio"
                                       name="answers[{{ $question->id }}]"
                                       value="{{ $i }}"
                                       @checked((string) old("answers.{$question->id}") === (string) $i)>
                                <span>{{ $i }}</span>
                            </label>
                        @endfor
                    </div>
                @elseif ($question->type === 'text')
                    <textarea name="answers[{{ $question->id }}]"
                              rows="3"
                              maxlength="500"
                              class="text-input"
                              placeholder="Ваш ответ (до 500 символов)">{{ old("answers.{$question->id}") }}</textarea>
                @endif

                @error("answers.{$question->id}")
                    <div class="field-error">{{ $message }}</div>
                @enderror
            </div>
        @endforeach

        <button type="submit" class="btn-submit">Отправить ответы</button>
    </form>
</div>
@endsection
