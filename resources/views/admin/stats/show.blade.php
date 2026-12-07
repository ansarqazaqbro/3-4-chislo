@extends('layouts.admin')

@section('title', 'Статистика — ' . $poll->title)

@section('content')
<div class="page-header">
    <div>
        <h1>Статистика опроса</h1>
        <div class="muted">
            {{ $poll->title }}
            @if ($poll->trashed())
                <span class="badge badge-danger">Опрос удалён</span>
            @endif
        </div>
    </div>
    <div class="page-actions">
        <a href="{{ route('admin.polls.responses.index', $poll) }}" class="btn btn-secondary">Ответы</a>
        @if (! $poll->trashed())
            <a href="{{ route('admin.polls.show', $poll) }}" class="btn btn-secondary">К опросу</a>
        @else
            <a href="{{ route('admin.polls.trashed') }}" class="btn btn-secondary">К удалённым</a>
        @endif
    </div>
</div>

<div class="card">
    <form method="GET" action="{{ route('admin.polls.stats', $poll) }}" class="filter-bar">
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
            <button type="submit" class="btn btn-primary">Показать</button>
            <a href="{{ route('admin.polls.stats', $poll) }}" class="btn btn-secondary">Сбросить</a>
        </div>
    </form>
</div>

<div class="card">
    <strong>Учтено прохождений:</strong> {{ \App\Support\RussianPlural::responses($stats['responses_count']) }}
    <span class="muted">(исключённые ответы не участвуют в расчётах)</span>
</div>

@foreach ($stats['questions'] as $q)
    <div class="card">
        <div style="display:flex;justify-content:space-between;align-items:baseline;gap:12px;flex-wrap:wrap;margin-bottom:12px;">
            <h2 class="card-title" style="margin:0;">{{ $q['position'] }}. {{ $q['text'] }}</h2>
            <div class="muted" style="font-size:13px;">
                Ответили: {{ \App\Support\RussianPlural::responses($q['answered']) }}
                @if (! $q['is_required'])
                    · Пропущено: {{ $q['skipped'] }}
                @endif
            </div>
        </div>

        @if ($q['type'] === 'single')
            @foreach ($q['options'] as $opt)
                <div class="bar-row">
                    <div class="bar-label">
                        <span>{{ $opt['text'] }}</span>
                        <span>{{ \App\Support\RussianPlural::responses($opt['count']) }} ({{ $opt['percent'] }}%)</span>
                    </div>
                    <div class="bar-track">
                        <div class="bar-fill" style="width: {{ $opt['percent'] }}%;"></div>
                    </div>
                </div>
            @endforeach
        @elseif ($q['type'] === 'multiple')
            <div class="help-text" style="margin-bottom:10px;">
                Процент рассчитан от числа ответивших на вопрос; сумма может превышать 100%.
            </div>
            @foreach ($q['options'] as $opt)
                <div class="bar-row">
                    <div class="bar-label">
                        <span>{{ $opt['text'] }}</span>
                        <span>{{ \App\Support\RussianPlural::responses($opt['count']) }} ({{ $opt['percent'] }}%)</span>
                    </div>
                    <div class="bar-track">
                        <div class="bar-fill" style="width: {{ min(100, $opt['percent']) }}%;"></div>
                    </div>
                </div>
            @endforeach
        @elseif ($q['type'] === 'scale')
            <p style="margin:0 0 12px;">
                <strong>Среднее:</strong> {{ $q['average'] !== null ? number_format($q['average'], 2, '.', '') : '—' }}
                &nbsp;|&nbsp;
                <strong>Медиана:</strong> {{ $q['median'] !== null ? $q['median'] : '—' }}
            </p>
            @php
                $scaleTotal = array_sum($q['distribution']);
            @endphp
            @foreach ($q['distribution'] as $score => $cnt)
                @php
                    $pct = $scaleTotal > 0 ? round(($cnt / $scaleTotal) * 100, 1) : 0;
                @endphp
                <div class="bar-row">
                    <div class="bar-label">
                        <span>Оценка {{ $score }}</span>
                        <span>{{ \App\Support\RussianPlural::responses($cnt) }} ({{ $pct }}%)</span>
                    </div>
                    <div class="bar-track">
                        <div class="bar-fill" style="width: {{ $pct }}%;"></div>
                    </div>
                </div>
            @endforeach
        @elseif ($q['type'] === 'text')
            @if ($q['latest_answers'] === [])
                <div class="muted">Текстовых ответов пока нет.</div>
            @else
                <div class="help-text" style="margin-bottom:8px;">Последние 10 ответов:</div>
                <ul style="margin:0;padding-left:18px;">
                    @foreach ($q['latest_answers'] as $ans)
                        <li style="margin-bottom:6px;">
                            {{ $ans['text'] }}
                            <span class="muted" style="font-size:12px;">({{ $ans['submitted_at_display'] }})</span>
                        </li>
                    @endforeach
                </ul>
            @endif
        @endif
    </div>
@endforeach
@endsection
