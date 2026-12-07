@extends('layouts.admin')

@section('title', 'API-токены — Admin Polls')

@section('content')
<div class="page-header">
    <h1>API-токены</h1>
</div>

@if (session('plain_api_token'))
    <div class="alert alert-info" style="display:flex;justify-content:space-between;align-items:center;gap:12px;flex-wrap:wrap;">
        <div>
            <strong>Новый Bearer-токен (показывается один раз):</strong>
            <span class="code-inline">{{ session('plain_api_token') }}</span>
        </div>
        <button type="button" class="btn btn-sm btn-primary" data-copy-text="{{ session('plain_api_token') }}">Копировать токен</button>
    </div>
@endif

<div class="card" style="max-width: 600px;">
    <h2 class="card-title">Выпустить новый токен</h2>
    <form method="POST" action="{{ route('admin.api-tokens.store') }}">
        @csrf
        <div class="form-group">
            <label for="name">Название токена (например, BI-аналитика)</label>
            <input id="name" type="text" name="name" maxlength="100" value="{{ old('name') }}"
                   class="form-control @error('name') is-invalid @enderror" required>
            @error('name')
                <div class="field-error">{{ $message }}</div>
            @enderror
        </div>
        <button type="submit" class="btn btn-primary">Создать токен</button>
    </form>
</div>

<div class="card table-wrap">
    <table>
        <thead>
            <tr>
                <th>ID</th>
                <th>Название</th>
                <th>Создал</th>
                <th>Создан ({{ config('polls.display_timezone') }})</th>
                <th>Последнее использование</th>
                <th>Статус</th>
                <th>Действие</th>
            </tr>
        </thead>
        <tbody>
            @forelse ($tokens as $token)
                <tr>
                    <td>{{ $token->id }}</td>
                    <td>{{ $token->name }}</td>
                    <td>{{ $token->user?->login ?? '—' }}</td>
                    <td>{{ \App\Support\TimezoneHelper::formatDisplay($token->created_at) }}</td>
                    <td>{{ \App\Support\TimezoneHelper::formatDisplay($token->last_used_at) }}</td>
                    <td>
                        @if ($token->isRevoked())
                            <span class="badge badge-danger">Отозван ({{ \App\Support\TimezoneHelper::formatDisplay($token->revoked_at) }})</span>
                        @else
                            <span class="badge badge-active">Активен</span>
                        @endif
                    </td>
                    <td>
                        @if (! $token->isRevoked())
                            <form method="POST" action="{{ route('admin.api-tokens.revoke', $token) }}" class="inline-form"
                                  data-confirm="Отозвать токен «{{ $token->name }}»?">
                                @csrf
                                @method('PATCH')
                                <button type="submit" class="btn btn-sm btn-danger">Отозвать</button>
                            </form>
                        @else
                            <span class="muted">—</span>
                        @endif
                    </td>
                </tr>
            @empty
                <tr>
                    <td colspan="7" class="muted">Токены ещё не созданы.</td>
                </tr>
            @endforelse
        </tbody>
    </table>
</div>
@endsection
