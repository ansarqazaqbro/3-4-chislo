@extends('layouts.admin')

@section('title', 'Короткие ссылки — ' . $poll->title)

@section('content')
<div class="page-header">
    <div>
        <h1>Короткие ссылки</h1>
        <div class="muted">Опрос: <a href="{{ route('admin.polls.show', $poll) }}">{{ $poll->title }}</a></div>
    </div>
    <div class="page-actions">
        <a href="{{ route('admin.polls.responses.index', $poll) }}" class="btn btn-secondary">Ответы</a>
        <a href="{{ route('admin.polls.stats', $poll) }}" class="btn btn-secondary">Статистика</a>
        <a href="{{ route('admin.polls.show', $poll) }}" class="btn btn-secondary">К опросу</a>
    </div>
</div>

@if (session('generated_short_link'))
    <div class="alert alert-info" style="display:flex;justify-content:space-between;align-items:center;gap:12px;flex-wrap:wrap;">
        <div>
            <strong>Сгенерированная ссылка:</strong>
            <span class="code-inline">{{ session('generated_short_link') }}</span>
        </div>
        <button type="button" class="btn btn-sm btn-primary" data-copy-text="{{ session('generated_short_link') }}">Копировать ссылку</button>
    </div>
@endif

@can('create', App\Models\ShortLink::class)
    <div class="card">
        <h2 class="card-title">Создать новую ссылку</h2>
        <form method="POST" action="{{ route('admin.polls.links.store', $poll) }}">
            @csrf
            <div class="form-grid">
                <div class="form-group">
                    <label for="name">Название канала / ссылки (до 64 символов)</label>
                    <input id="name" type="text" name="name" maxlength="64" value="{{ old('name') }}"
                           class="form-control @error('name') is-invalid @enderror" required>
                    @error('name')
                        <div class="field-error">{{ $message }}</div>
                    @enderror
                </div>

                <div class="form-group">
                    <label for="response_limit">Лимит прохождений (опционально)</label>
                    <input id="response_limit" type="number" name="response_limit" min="1" value="{{ old('response_limit') }}"
                           class="form-control @error('response_limit') is-invalid @enderror" placeholder="Без лимита">
                    @error('response_limit')
                        <div class="field-error">{{ $message }}</div>
                    @enderror
                </div>

                <div class="form-group">
                    <label for="expires_at">Срок действия до ({{ config('polls.display_timezone') }})</label>
                    <input id="expires_at" type="datetime-local" name="expires_at" value="{{ old('expires_at') }}"
                           class="form-control @error('expires_at') is-invalid @enderror">
                    @error('expires_at')
                        <div class="field-error">{{ $message }}</div>
                    @enderror
                </div>

                <div class="form-group">
                    <label for="is_active">Состояние</label>
                    <select id="is_active" name="is_active" class="form-control">
                        <option value="1" @selected(old('is_active', '1') === '1')>Активна сразу</option>
                        <option value="0" @selected(old('is_active') === '0')>Отключена</option>
                    </select>
                </div>
            </div>

            <button type="submit" class="btn btn-primary">Сгенерировать ссылку</button>
        </form>
    </div>
@endcan

<div class="card table-wrap">
    <table>
        <thead>
            <tr>
                <th>URL</th>
                <th>Название</th>
                <th>Переходы</th>
                <th>Прохождения</th>
                <th>Конверсия</th>
                <th>Остаток лимита</th>
                <th>Срок ({{ config('polls.display_timezone') }})</th>
                <th>Статус</th>
                <th>Действия</th>
            </tr>
        </thead>
        <tbody>
            @forelse ($shortLinks as $link)
                @php
                    $status = $link->computed_status;
                    $badgeClass = match ($status) {
                        'active' => 'badge-active',
                        'expired', 'limit_reached' => 'badge-warning',
                        default => 'badge-inactive',
                    };
                @endphp
                <tr>
                    <td>
                        <span class="code-inline">{{ $link->public_url }}</span>
                        <button type="button" class="btn btn-sm btn-secondary" data-copy-text="{{ $link->public_url }}">Копировать</button>
                    </td>
                    <td>{{ $link->name }}</td>
                    <td>{{ $link->visits_count }}</td>
                    <td>{{ $link->responses_count }}</td>
                    <td>{{ $link->conversion }}</td>
                    <td>{{ $link->remaining_limit !== null ? $link->remaining_limit . ' из ' . $link->response_limit : 'Без лимита' }}</td>
                    <td>{{ \App\Support\TimezoneHelper::formatDisplay($link->expires_at) }}</td>
                    <td><span class="badge {{ $badgeClass }}">{{ $link->status_label }}</span></td>
                    <td class="actions-cell">
                        @can('toggle', $link)
                            <form method="POST" action="{{ route('admin.polls.links.toggle', [$poll, $link]) }}" class="inline-form">
                                @csrf
                                @method('PATCH')
                                <button type="submit" class="btn btn-sm btn-secondary">
                                    {{ $link->is_active ? 'Отключить' : 'Включить' }}
                                </button>
                            </form>
                        @endcan
                        @can('delete', $link)
                            <form method="POST" action="{{ route('admin.polls.links.destroy', [$poll, $link]) }}" class="inline-form"
                                  data-confirm="Удалить ссылку «{{ $link->name }}» ({{ $link->code }})? Собранные ответы сохранятся.">
                                @csrf
                                @method('DELETE')
                                <button type="submit" class="btn btn-sm btn-danger">Удалить</button>
                            </form>
                        @endcan
                    </td>
                </tr>
            @empty
                <tr>
                    <td colspan="9" class="muted">Короткие ссылки ещё не созданы.</td>
                </tr>
            @endforelse
        </tbody>
    </table>
</div>
@endsection
