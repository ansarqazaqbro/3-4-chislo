@extends('layouts.admin')

@section('title', 'Опросы — Admin Polls')

@section('content')
<div class="page-header">
    <h1>Опросы</h1>
    <div class="page-actions">
        @can('create', App\Models\Poll::class)
            <a href="{{ route('admin.polls.create') }}" class="btn btn-primary">+ Создать опрос</a>
        @endcan
        @can('import', App\Models\Poll::class)
            <a href="{{ route('admin.polls.import') }}" class="btn btn-secondary">Импорт из JSON</a>
        @endcan
        <a href="{{ route('admin.polls.trashed') }}" class="btn btn-secondary">Удалённые опросы</a>
    </div>
</div>

<div class="card">
    <form method="GET" action="{{ route('admin.polls.index') }}" class="filter-bar">
        <div class="form-group">
            <label for="search">Поиск по заголовку</label>
            <input id="search" type="text" name="search" value="{{ $filters['search'] }}" class="form-control" placeholder="Название опроса">
        </div>
        <div class="form-group">
            <label for="category_id">Категория</label>
            <select id="category_id" name="category_id" class="form-control">
                <option value="">Все категории</option>
                @foreach ($categories as $category)
                    <option value="{{ $category->id }}" @selected((string) $filters['category_id'] === (string) $category->id)>
                        {{ $category->title }}
                    </option>
                @endforeach
            </select>
        </div>
        <div class="form-group">
            <label for="status">Статус</label>
            <select id="status" name="status" class="form-control">
                <option value="">Все статусы</option>
                @foreach (\App\Models\Poll::STATUS_LABELS as $statusKey => $statusLabel)
                    <option value="{{ $statusKey }}" @selected($filters['status'] === $statusKey)>{{ $statusLabel }}</option>
                @endforeach
            </select>
        </div>
        <div class="form-group">
            <label for="sort">Сортировка</label>
            <select id="sort" name="sort" class="form-control">
                <option value="created_desc" @selected($filters['sort'] === 'created_desc')>Сначала новые</option>
                <option value="created_asc" @selected($filters['sort'] === 'created_asc')>Сначала старые</option>
                <option value="responses_desc" @selected($filters['sort'] === 'responses_desc')>Больше ответов</option>
                <option value="responses_asc" @selected($filters['sort'] === 'responses_asc')>Меньше ответов</option>
            </select>
        </div>
        <div class="form-group">
            <button type="submit" class="btn btn-primary">Применить</button>
            <a href="{{ route('admin.polls.index') }}" class="btn btn-secondary">Сбросить</a>
        </div>
    </form>
</div>

<div class="card table-wrap">
    <table>
        <thead>
            <tr>
                <th>ID</th>
                <th>Заголовок</th>
                <th>Категория</th>
                <th>Статус</th>
                <th>Вопросов</th>
                <th>Ответов</th>
                <th>Создан ({{ config('polls.display_timezone') }})</th>
                <th>Действия</th>
            </tr>
        </thead>
        <tbody>
            @forelse ($polls as $poll)
                <tr>
                    <td>{{ $poll->id }}</td>
                    <td><a href="{{ route('admin.polls.show', $poll) }}">{{ $poll->title }}</a></td>
                    <td>{{ $poll->category?->title ?? '—' }}</td>
                    <td><span class="badge badge-{{ $poll->status }}">{{ $poll->status_label }}</span></td>
                    <td>{{ $poll->questions_count }}</td>
                    <td>{{ $poll->responses_count }}</td>
                    <td>{{ \App\Support\TimezoneHelper::formatDisplay($poll->created_at) }}</td>
                    <td class="actions-cell">
                        <a href="{{ route('admin.polls.show', $poll) }}" class="btn btn-sm btn-secondary">Открыть</a>
                        <a href="{{ route('admin.polls.links.index', $poll) }}" class="btn btn-sm btn-secondary">Ссылки</a>
                        <a href="{{ route('admin.polls.responses.index', $poll) }}" class="btn btn-sm btn-secondary">Ответы</a>
                        <a href="{{ route('admin.polls.stats', $poll) }}" class="btn btn-sm btn-secondary">Статистика</a>
                        @can('update', $poll)
                            <a href="{{ route('admin.polls.edit', $poll) }}" class="btn btn-sm btn-secondary">Редактировать</a>
                        @endcan
                        @can('copy', $poll)
                            <form method="POST" action="{{ route('admin.polls.copy', $poll) }}" class="inline-form">
                                @csrf
                                <button type="submit" class="btn btn-sm btn-secondary">Копировать</button>
                            </form>
                        @endcan
                        @can('delete', $poll)
                            <form method="POST" action="{{ route('admin.polls.destroy', $poll) }}" class="inline-form" data-confirm="Переместить опрос «{{ $poll->title }}» в удалённые?">
                                @csrf
                                @method('DELETE')
                                <button type="submit" class="btn btn-sm btn-danger">Удалить</button>
                            </form>
                        @endcan
                    </td>
                </tr>
            @empty
                <tr>
                    <td colspan="8" class="muted">Опросы не найдены.</td>
                </tr>
            @endforelse
        </tbody>
    </table>

    {{ $polls->links() }}
</div>
@endsection
