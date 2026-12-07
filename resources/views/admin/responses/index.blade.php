@extends('layouts.admin')

@section('title', 'Ответы — ' . $poll->title)

@section('content')
<div class="page-header">
    <div>
        <h1>Ответы на опрос</h1>
        <div class="muted">
            {{ $poll->title }}
            @if ($poll->trashed())
                <span class="badge badge-danger">Опрос удалён</span>
            @endif
        </div>
    </div>
    <div class="page-actions">
        <a href="{{ route('admin.polls.responses.export', array_merge(['poll' => $poll], request()->only(['short_link_id', 'date_from', 'date_to', 'only_suspicious']))) }}"
           class="btn btn-primary">Экспорт CSV</a>
        <a href="{{ route('admin.polls.stats', $poll) }}" class="btn btn-secondary">Статистика</a>
        @if (! $poll->trashed())
            <a href="{{ route('admin.polls.show', $poll) }}" class="btn btn-secondary">К опросу</a>
        @else
            <a href="{{ route('admin.polls.trashed') }}" class="btn btn-secondary">К удалённым</a>
        @endif
    </div>
</div>

<div class="card">
    <form method="GET" action="{{ route('admin.polls.responses.index', $poll) }}" class="filter-bar">
        <div class="form-group">
            <label for="short_link_id">Ссылка</label>
            <select id="short_link_id" name="short_link_id" class="form-control">
                <option value="">Все ссылки</option>
                @foreach ($shortLinks as $link)
                    <option value="{{ $link->id }}" @selected((string) $filters['short_link_id'] === (string) $link->id)>
                        {{ $link->name }} ({{ $link->code }})
                    </option>
                @endforeach
                <option value="deleted" @selected($filters['short_link_id'] === 'deleted')>Удалённые ссылки</option>
            </select>
        </div>

        <div class="form-group">
            <label for="date_from">С даты ({{ config('polls.display_timezone') }})</label>
            <input id="date_from" type="date" name="date_from" value="{{ $filters['date_from'] }}" class="form-control">
        </div>

        <div class="form-group">
            <label for="date_to">По дату ({{ config('polls.display_timezone') }})</label>
            <input id="date_to" type="date" name="date_to" value="{{ $filters['date_to'] }}" class="form-control">
        </div>

        <div class="form-group">
            <label style="display:flex;align-items:center;gap:6px;margin-bottom:8px;">
                <input type="checkbox" name="only_suspicious" value="1" @checked($filters['only_suspicious'])>
                Только подозрительные
            </label>
        </div>

        <div class="form-group">
            <button type="submit" class="btn btn-primary">Фильтровать</button>
            <a href="{{ route('admin.polls.responses.index', $poll) }}" class="btn btn-secondary">Сбросить</a>
        </div>
    </form>
</div>

<div class="card table-wrap">
    <table>
        <thead>
            <tr>
                <th>ID</th>
                <th>Дата ({{ config('polls.display_timezone') }})</th>
                <th>Длительность</th>
                <th>Ссылка</th>
                <th>IP / User-Agent</th>
                <th>Ответы (снэпшот)</th>
                <th>Статус</th>
                @if (! $poll->trashed() && auth()->user()->isAdmin())
                    <th>Действие</th>
                @endif
            </tr>
        </thead>
        <tbody>
            @forelse ($responses as $response)
                <tr>
                    <td>{{ $response->id }}</td>
                    <td>{{ \App\Support\TimezoneHelper::formatDisplay($response->submitted_at, 'd.m.Y H:i:s') }}</td>
                    <td>
                        <div>{{ $response->formatted_duration }}</div>
                        @if ($response->is_suspicious)
                            <span class="badge badge-warning">Подозрительное</span>
                        @endif
                    </td>
                    <td>
                        @if ($response->shortLink)
                            {{ $response->shortLink->name }}
                            <div class="code-inline">{{ $response->shortLink->code }}</div>
                        @elseif ($response->short_link_code)
                            {{ $response->short_link_name ?? 'Ссылка' }}
                            <div class="code-inline">{{ $response->short_link_code }}</div>
                            <div class="muted">(удалена)</div>
                        @else
                            —
                        @endif
                    </td>
                    <td style="max-width: 240px; word-break: break-word;">
                        <div><strong>{{ $response->ip_address }}</strong></div>
                        <div class="muted" style="font-size:12px;">{{ $response->user_agent ?? '—' }}</div>
                    </td>
                    <td style="min-width: 280px;">
                        @foreach ($response->answers->groupBy('question_id') as $group)
                            @php
                                $first = $group->first();
                                $vals = $group->map(function ($ans) {
                                    if ($ans->option_text_snapshot !== null) return $ans->option_text_snapshot;
                                    if ($ans->scale_value !== null) return (string) $ans->scale_value;
                                    return (string) ($ans->text_value ?? '');
                                })->filter(fn ($v) => $v !== '')->implode(' | ');
                            @endphp
                            <div style="margin-bottom: 6px;">
                                <div style="font-size:12px;font-weight:600;">{{ $first->question_text_snapshot }}</div>
                                <div>{{ $vals !== '' ? $vals : '—' }}</div>
                            </div>
                        @endforeach
                    </td>
                    <td>
                        @if ($response->is_excluded)
                            <span class="badge badge-danger">Исключён</span>
                        @else
                            <span class="badge badge-active">Учитывается</span>
                        @endif
                    </td>
                    @if (! $poll->trashed() && auth()->user()->isAdmin())
                        <td>
                            <form method="POST" action="{{ route('admin.polls.responses.exclude', [$poll, $response]) }}">
                                @csrf
                                @method('PATCH')
                                <button type="submit" class="btn btn-sm {{ $response->is_excluded ? 'btn-secondary' : 'btn-danger' }}">
                                    {{ $response->is_excluded ? 'Вернуть' : 'Исключить' }}
                                </button>
                            </form>
                        </td>
                    @endif
                </tr>
            @empty
                <tr>
                    <td colspan="8" class="muted">Ответов по заданным параметрам не найдено.</td>
                </tr>
            @endforelse
        </tbody>
    </table>

    {{ $responses->links() }}
</div>
@endsection
