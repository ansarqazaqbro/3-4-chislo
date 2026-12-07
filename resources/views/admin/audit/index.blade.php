@extends('layouts.admin')

@section('title', 'Журнал действий — Admin Polls')

@section('content')
<div class="page-header">
    <h1>Журнал действий</h1>
</div>

<div class="card">
    <form method="GET" action="{{ route('admin.audit.index') }}" class="filter-bar">
        <div class="form-group">
            <label for="user_id">Пользователь</label>
            <select id="user_id" name="user_id" class="form-control">
                <option value="">Все пользователи</option>
                @foreach ($users as $user)
                    <option value="{{ $user->id }}" @selected((string) $filters['user_id'] === (string) $user->id)>
                        {{ $user->login }} ({{ $user->name }})
                    </option>
                @endforeach
            </select>
        </div>

        <div class="form-group">
            <label for="entity_type">Сущность</label>
            <select id="entity_type" name="entity_type" class="form-control">
                <option value="">Все сущности</option>
                @foreach ($entityTypes as $key => $label)
                    <option value="{{ $key }}" @selected($filters['entity_type'] === $key)>{{ $label }}</option>
                @endforeach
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
            <button type="submit" class="btn btn-primary">Фильтровать</button>
            <a href="{{ route('admin.audit.index') }}" class="btn btn-secondary">Сбросить</a>
        </div>
    </form>
</div>

<div class="card table-wrap">
    <table>
        <thead>
            <tr>
                <th>Дата ({{ config('polls.display_timezone') }})</th>
                <th>Пользователь</th>
                <th>IP</th>
                <th>Действие</th>
                <th>Сущность</th>
                <th>Старые значения</th>
                <th>Новые значения</th>
            </tr>
        </thead>
        <tbody>
            @forelse ($logs as $log)
                <tr>
                    <td>{{ \App\Support\TimezoneHelper::formatDisplay($log->created_at, 'd.m.Y H:i:s') }}</td>
                    <td>{{ $log->user ? $log->user->login . ' (' . $log->user->name . ')' : '—' }}</td>
                    <td>{{ $log->ip_address ?? '—' }}</td>
                    <td><span class="code-inline">{{ $log->action }}</span></td>
                    <td>{{ $entityTypes[$log->entity_type] ?? $log->entity_type }} #{{ $log->entity_id ?? '—' }}</td>
                    <td>
                        @if ($log->old_values)
                            <pre class="json-box">{{ json_encode($log->old_values, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT) }}</pre>
                        @else
                            <span class="muted">—</span>
                        @endif
                    </td>
                    <td>
                        @if ($log->new_values)
                            <pre class="json-box">{{ json_encode($log->new_values, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT) }}</pre>
                        @else
                            <span class="muted">—</span>
                        @endif
                    </td>
                </tr>
            @empty
                <tr>
                    <td colspan="7" class="muted">Записей в журнале не найдено.</td>
                </tr>
            @endforelse
        </tbody>
    </table>

    {{ $logs->links() }}
</div>
@endsection
