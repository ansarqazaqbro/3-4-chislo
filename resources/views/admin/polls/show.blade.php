@extends('layouts.admin')

@section('title', $poll->title . ' — Admin Polls')

@section('content')
<div class="page-header">
    <h1>{{ $poll->title }}</h1>
    <div class="page-actions">
        <a href="{{ route('admin.polls.links.index', $poll) }}" class="btn btn-secondary">Короткие ссылки ({{ $poll->short_links_count }})</a>
        <a href="{{ route('admin.polls.responses.index', $poll) }}" class="btn btn-secondary">Ответы ({{ $poll->responses_count }})</a>
        <a href="{{ route('admin.polls.stats', $poll) }}" class="btn btn-secondary">Статистика</a>
        @can('update', $poll)
            <a href="{{ route('admin.polls.edit', $poll) }}" class="btn btn-primary">Редактировать</a>
        @endcan
        @can('copy', $poll)
            <form method="POST" action="{{ route('admin.polls.copy', $poll) }}" class="inline-form">
                @csrf
                <button type="submit" class="btn btn-secondary">Копировать</button>
            </form>
        @endcan
    </div>
</div>

<div class="card">
    <div style="display:flex;justify-content:space-between;align-items:flex-start;gap:16px;flex-wrap:wrap;">
        <div>
            <p><strong>Статус:</strong> <span class="badge badge-{{ $poll->status }}">{{ $poll->status_label }}</span></p>
            <p><strong>Категория:</strong> {{ $poll->category?->title ?? '—' }}</p>
            <p><strong>Период ({{ config('polls.display_timezone') }}):</strong>
                {{ \App\Support\TimezoneHelper::formatDisplay($poll->starts_at) }} —
                {{ \App\Support\TimezoneHelper::formatDisplay($poll->ends_at) }}
            </p>
            @if ($poll->description)
                <p><strong>Описание:</strong> {{ $poll->description }}</p>
            @endif
        </div>

        @can('changeStatus', $poll)
            <div class="actions-cell">
                @if ($poll->isDraft())
                    <form method="POST" action="{{ route('admin.polls.status', $poll) }}" class="inline-form">
                        @csrf
                        <input type="hidden" name="status" value="published">
                        <button type="submit" class="btn btn-primary">Опубликовать</button>
                    </form>
                @elseif ($poll->isPublished())
                    <form method="POST" action="{{ route('admin.polls.status', $poll) }}" class="inline-form">
                        @csrf
                        <input type="hidden" name="status" value="closed">
                        <button type="submit" class="btn btn-secondary">Закрыть опрос</button>
                    </form>
                @elseif ($poll->isClosed())
                    <form method="POST" action="{{ route('admin.polls.status', $poll) }}" class="inline-form">
                        @csrf
                        <input type="hidden" name="status" value="published">
                        <button type="submit" class="btn btn-primary" @disabled(! $poll->canRepublish())>Опубликовать повторно</button>
                    </form>
                @endif

                @can('delete', $poll)
                    <form method="POST" action="{{ route('admin.polls.destroy', $poll) }}" class="inline-form" data-confirm="Переместить опрос в удалённые?">
                        @csrf
                        @method('DELETE')
                        <button type="submit" class="btn btn-danger">Удалить опрос</button>
                    </form>
                @endcan
            </div>
        @endcan
    </div>

    @error('status')
        <div class="alert alert-error" style="margin-top:12px;margin-bottom:0;">{{ $message }}</div>
    @enderror
</div>

<div class="card">
    <h2 class="card-title">Структура вопросов ({{ $poll->questions->count() }})</h2>
    @foreach ($poll->questions as $question)
        <div class="question-card">
            <div>
                <strong>{{ $question->position }}. {{ $question->text }}</strong>
                <span class="badge badge-draft">{{ $question->type_label }}</span>
                <span class="muted">{{ $question->is_required ? 'обязательный' : 'необязательный' }}</span>
            </div>
            @if (in_array($question->type, ['single', 'multiple'], true))
                @if ($question->type === 'multiple')
                    <div class="help-text">Допустимый выбор: от {{ $question->min_choices }} до {{ $question->max_choices }}</div>
                @endif
                <ul style="margin:8px 0 0;padding-left:20px;">
                    @foreach ($question->options as $option)
                        <li>{{ $option->text }}</li>
                    @endforeach
                </ul>
            @elseif ($question->type === 'scale')
                <div class="help-text">Шкала: 1 .. {{ $question->scale_max }}</div>
            @endif
        </div>
    @endforeach
</div>
@endsection
